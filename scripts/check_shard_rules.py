#!/usr/bin/env python3
"""Check the shard-ready rules (docs/shard-ready-rules.md) without a database.

It reads the ORM mapping, the migrations, tests/Citus/tables.json and src/.
It prints one line per violation and exits with 1 when there is any.

A new migration must not delete data; this finds the usual statements, not every way to do it. PR_LABELS, the labels of the pull request one per line or
separated by commas, allows it with `approved-config-change`. A migration that is already on
`origin/main` passed this check there; without that branch every migration counts as new.
"""

from __future__ import annotations

import argparse
import json
import os
import re
import subprocess
import sys
import xml.etree.ElementTree as ElementTree
from dataclasses import dataclass, field
from pathlib import Path

TENANT_COLUMN = "tenant_id"
TENANT_FIELD = "tenantId"
TABLE_KINDS = ("reference", "distributed", "local")

# Only these files may talk to the database without the ORM or the tenant filter.
DIRECT_ACCESS_ALLOWED = {
    "src/Internal/HealthCheck/Application/EventSub/DBCheckSubscriber.php": "database probe",
    "src/Shared/Application/Validator/Executor/RequestLimitingExecutor.php": "runs GraphQL, not SQL",
    "src/Shared/Infrastructure/Database/DatabaseCleaner.php": "test data cleanup",
    "src/Shared/Infrastructure/Database/RuntimeRightsGranter.php": "rights on tables, reads and writes no row",
    "src/Shared/Infrastructure/Bus/Event/IdempotentExecutor.php": "atomic claims; every statement names tenant_id",
    "src/Shared/Infrastructure/Filter/TenantFilter.php": "the tenant filter",
    "src/Shared/Infrastructure/Filter/TenantFilterActivator.php": "the tenant filter",
}

PHP_TOKEN = re.compile(
    r"""
    (?P<comment>/\*.*?\*/|//[^\n]*|\#(?!\[)[^\n]*)
    |(?P<heredoc><<<[ \t]*(?P<quote>['"]?)(?P<label>\w+)(?P=quote)\n(?P<body>.*?)\n[ \t]*(?P=label)\b)
    |(?P<single>'(?:\\.|[^'\\])*')
    |(?P<double>"(?:\\.|[^"\\])*")
    """,
    re.VERBOSE | re.DOTALL,
)

DIRECT_ACCESS = (
    (re.compile(r"->\s*getConnection\s*\(", re.I), "uses the database connection directly"),
    (re.compile(r"\bcreateNativeQuery\b|\bResultSetMapping", re.I), "uses a native query"),
    (re.compile(r"\bDoctrine\\DBAL\\(?:Connection|DriverManager)\b"), "uses the database connection directly"),
    (
        re.compile(r"->\s*(?:executeQuery|executeStatement|prepare|fetch(?:AllA|A|One|First|AllN|N)\w*)\s*\(", re.I),
        "runs SQL directly",
    ),
    (re.compile(r"->\s*(?:disable|suspend)\s*\(", re.I), "switches a Doctrine filter off"),
)
RAW_SQL = re.compile(
    r"^\s*(?:SELECT\s.+\sFROM\s+(?!App\\)|INSERT\s+INTO\s|UPDATE\s+(?!App\\)\S+\s+SET\s"
    r"|DELETE\s+FROM\s+(?!App\\)|TRUNCATE\s+TABLE\s|WITH\s+\w+\s+AS\s*\(|SET\s+(?:SESSION|LOCAL)\s)",
    re.I | re.S,
)
SEQUENCE = re.compile(
    r"\b(?:small|big)?serial\d?\b|\bnextval\s*\(|\bcreate\s+sequence\b|\bas\s+identity\b|\bauto_increment\b", re.I
)
IDENTIFIER = r'(?:"?public"?\.)?"?(?P<{0}>[a-z_][a-z0-9_]*)"?'
CREATE_TABLE = re.compile(
    r"\bcreate\s+(?:unlogged\s+)?table\s+(?:if\s+not\s+exists\s+)?(?:" + IDENTIFIER.format("table") + r"\s*\()?", re.I
)
UNIQUE_INDEX = re.compile(
    r"\bcreate\s+unique\s+index\s+(?:concurrently\s+)?(?:if\s+not\s+exists\s+)?\S+\s+on\s+(?:only\s+)?"
    + IDENTIFIER.format("table") + r"\s*(?:using\s+\w+\s*)?\(",
    re.I,
)
ALTER_TABLE = re.compile(
    r"\balter\s+table\s+(?:if\s+exists\s+)?(?:only\s+)?" + IDENTIFIER.format("table") + r"\s+(?P<action>.*)", re.I | re.S
)
KEY = re.compile(r"\b(?P<kind>primary\s+key|unique)\s*(?:nulls\s+(?:not\s+)?distinct\s*)?\(", re.I)
INLINE_KEY = re.compile(r"\b(?P<kind>primary\s+key|unique)\b(?!\s*(?:nulls\s+(?:not\s+)?distinct\s*)?\()", re.I)
FOREIGN_KEY = re.compile(r"\bforeign\s+key\s*\(", re.I)
REFERENCES = re.compile(r"\breferences\s+" + IDENTIFIER.format("target"), re.I)
DELETION = re.compile(
    r"\b(?:drop\s+(?:foreign\s+)?(?:table|column|schema|database|owned)|delete\s+from)\b|\btruncate\s+[\w\"{$%]"
    r"|->\s*drop(?:Table|Column|Schema|Database)\s*\(",
    re.I,
)
ALTER_STATEMENT = re.compile(r"""\balter\s+table\b(?:(?!["']\s*,\s*["'\[\]$)])[^;])*""", re.I)
# PostgreSQL takes `DROP name` for `DROP COLUMN name`.
DROP_COLUMN = re.compile(r"\bdrop\s+(?!\s|(?:constraint|default|not|expression|identity)\b)", re.I)
# What stands between two parts of one statement: the end and start of joined strings, and a comment of SQL.
SEAM = re.compile(r"""["']\s*\.\s*["']|/\*.*?\*/|\\(?=["'])""", re.S)
APPROVAL = "approved-config-change"
JOIN_CALL = re.compile(r"->\s*(?:inner|left)?join\s*\(", re.I)
DQL_JOIN = re.compile(r"\bjoin\s+(?P<target>[\w\\.]+)", re.I)


@dataclass
class Tables:
    """The table list that the Citus guard uses too."""

    kinds: dict[str, str]

    def kind(self, table: str) -> str | None:
        return self.kinds.get(table)

    def is_tenant(self, table: str) -> bool:
        return self.kind(table) == "distributed"


@dataclass
class Php:
    """A PHP file without comments, and its string literals."""

    code: str
    strings: list[tuple[int, str]] = field(default_factory=list)

    def line(self, position: int) -> int:
        return self.code.count("\n", 0, position) + 1


def read_tables(path: Path) -> Tables:
    listed = json.loads(path.read_text(encoding="utf-8"))
    unknown = set(listed) - set(TABLE_KINDS)
    if unknown:
        raise ValueError(f"{path.name}: unknown table kinds {sorted(unknown)}")
    kinds: dict[str, str] = {}
    for kind, names in listed.items():
        for name in names:
            if name in kinds:
                raise ValueError(f"{path.name}: {name} is listed twice")
            kinds[name] = kind
    return Tables(kinds)


def read_php(path: Path) -> Php:
    source = path.read_text(encoding="utf-8")
    strings: list[tuple[int, str]] = []

    def blank_comment(match: re.Match[str]) -> str:
        if match["comment"] is not None:
            return re.sub(r"[^\n]", " ", match[0])
        body = match["body"] if match["heredoc"] else match[0][1:-1]
        strings.append((match.start(), body))
        return match[0]

    return Php(PHP_TOKEN.sub(blank_comment, source), strings)


def parenthesised(text: str, start: int) -> str:
    """Return what stands between the parenthesis before `start` and its partner."""
    depth = 1
    for position in range(start, len(text)):
        depth += {"(": 1, ")": -1}.get(text[position], 0)
        if depth == 0:
            return text[start:position]
    return text[start:]


def split_top_level(text: str) -> list[str]:
    parts, depth, current = [], 0, ""
    for character in text:
        depth += {"(": 1, ")": -1}.get(character, 0)
        if character == "," and depth == 0:
            parts.append(current)
            current = ""
        else:
            current += character
    return [part.strip() for part in [*parts, current] if part.strip()]


def column_names(text: str) -> list[str]:
    return [re.split(r"\s+", part.strip().lower())[0].strip('"') for part in split_top_level(text)]


class ShardRules:
    def __init__(self, root: Path) -> None:
        self.root = root
        self.violations: list[str] = []
        self.tables = read_tables(root / "tests/Citus/tables.json")
        self.tenant_entities: set[str] = set()
        self.tenant_associations: set[str] = set()

    def check(self) -> list[str]:
        self.check_mappings()
        for path in sorted((self.root / "migrations").glob("**/*.php")):
            self.check_migration(path)
        for path in sorted((self.root / "src").glob("**/*.php")):
            self.check_source(path)
        return self.violations

    def report(self, path: Path, message: str, line: int | None = None) -> None:
        place = path.relative_to(self.root).as_posix() + (f":{line}" if line else "")
        self.violations.append(f"{place}: {message}")

    # Mapping -----------------------------------------------------------------

    def check_mappings(self) -> None:
        entities = []
        for path in sorted((self.root / "config/doctrine").glob("*.orm.xml")):
            tree = ElementTree.parse(path).getroot()
            for element in tree.iter():
                element.tag = element.tag.rsplit("}", 1)[-1]
            entities += [(path, entity) for entity in tree.iter("entity")]
        table_of = {entity.get("name", ""): entity.get("table", "") for _, entity in entities}
        self.tenant_entities = {name for name, table in table_of.items() if self.tables.is_tenant(table)}
        for path, entity in entities:
            self.check_entity(path, entity, table_of)

    def check_entity(self, path: Path, entity: ElementTree.Element, table_of: dict[str, str]) -> None:
        table = entity.get("table", "")
        columns = [item.get("column", item.get("name", "")) for item in [*entity.iter("id"), *entity.iter("field")]]
        self.check_listed(path, table, TENANT_COLUMN in columns)
        for generator in entity.iter("generator"):
            if generator.get("strategy", "AUTO") != "NONE":
                self.report(path, f"{table} lets the database generate its id; use a ULID and strategy NONE")
        self.check_associations(path, entity, table_of)
        if not self.tables.is_tenant(table):
            return
        self.check_key(path, table, "primary key", [i.get("column", i.get("name", "")) for i in entity.iter("id")])
        for unique in entity.iter("unique-constraint"):
            self.check_key(path, table, "unique key", (unique.get("columns") or "").split(","))
        for item in [*entity.iter("field"), *entity.iter("join-column")]:
            if item.get("unique") == "true":
                self.check_key(path, table, "unique key", [item.get("column", item.get("name", ""))])

    def check_associations(self, path: Path, entity: ElementTree.Element, table_of: dict[str, str]) -> None:
        for kind in ("many-to-one", "one-to-one", "one-to-many", "many-to-many"):
            for association in entity.iter(kind):
                target = association.get("target-entity", "")
                if target not in self.tenant_entities:
                    continue
                self.tenant_associations.add(association.get("field", ""))
                joined = [column.get("name", "") for column in association.iter("join-column")]
                if joined and self.tables.is_tenant(entity.get("table", "")):
                    self.check_key(path, entity.get("table", ""), f"foreign key to {table_of[target]}", joined)

    # Keys --------------------------------------------------------------------

    def check_listed(self, path: Path, table: str, has_tenant: bool, line: int | None = None) -> None:
        kind = self.tables.kind(table)
        if kind is None:
            self.report(path, f"{table} is not in tests/Citus/tables.json", line)
        elif kind == "distributed" and not has_tenant:
            self.report(path, f"{table} is a tenant table without {TENANT_COLUMN}", line)
        elif kind != "distributed" and has_tenant:
            self.report(path, f"{table} has {TENANT_COLUMN}, so it must be listed as distributed", line)

    def check_key(self, path: Path, table: str, kind: str, columns: list[str], line: int | None = None) -> None:
        names = [column.strip() for column in columns]
        if self.tables.is_tenant(table) and TENANT_COLUMN not in names:
            self.report(path, f"{table}: the {kind} ({', '.join(names)}) needs {TENANT_COLUMN}", line)

    # Migrations --------------------------------------------------------------

    def is_released(self, path: Path) -> bool:
        """Tell whether origin/main has this very file."""
        name = path.relative_to(self.root).as_posix()
        command = ["git", "-C", str(self.root), "show", f"refs/remotes/origin/main:./{name}"]
        done = subprocess.run(command, capture_output=True, check=False)
        return done.returncode == 0 and done.stdout == path.read_bytes()

    def check_deletion(self, path: Path, php: Php) -> None:
        code = SEAM.sub(lambda match: "\n" * match[0].count("\n") or " " * match[0].startswith("/*"), php.code)
        places = {match.start() for match in DELETION.finditer(code)}
        for alter in ALTER_STATEMENT.finditer(code):
            places |= {alter.start() for _ in DROP_COLUMN.finditer(alter[0])}
        lines = sorted({code.count("\n", 0, place) + 1 for place in places})
        labels = re.split(r"\s*[,\n]\s*", os.environ.get("PR_LABELS", "").strip())
        if lines and APPROVAL not in labels and not self.is_released(path):
            for line in lines:
                self.report(path, f"deletes data; that needs the label {APPROVAL} on the pull request", line)

    def check_migration(self, path: Path) -> None:
        php = read_php(path)
        self.check_deletion(path, php)
        for match in re.finditer(r"->\s*createTable\s*\(", php.code):
            self.report(path, "write CREATE TABLE as SQL, so that this check can read it", php.line(match.start()))
        for position, sql in php.strings:
            line = php.line(position)
            if SEQUENCE.search(sql):
                self.report(path, "uses a sequence id; use a ULID", line)
            for match in CREATE_TABLE.finditer(sql):
                self.check_create_table(path, sql, match, line)
            for match in UNIQUE_INDEX.finditer(sql):
                self.check_key(path, match["table"], "unique key", column_names(parenthesised(sql, match.end())), line)
            alter = ALTER_TABLE.search(sql)
            if alter is not None:
                self.check_definitions(path, alter["table"], split_top_level(alter["action"]), line)

    def check_create_table(self, path: Path, sql: str, match: re.Match[str], line: int) -> None:
        if match["table"] is None:
            self.report(path, "write the table name in CREATE TABLE literally, so that this check can read it", line)
            return
        definitions = split_top_level(parenthesised(sql, match.end()))
        columns = [column_names(definition)[0] for definition in definitions]
        self.check_listed(path, match["table"], TENANT_COLUMN in columns, line)
        self.check_definitions(path, match["table"], definitions, line)
        if self.tables.is_tenant(match["table"]) and not re.search(r"\bprimary\s+key\b", sql, re.I):
            self.report(path, f"{match['table']} has no primary key", line)

    def check_definitions(self, path: Path, table: str, definitions: list[str], line: int) -> None:
        for definition in definitions:
            text = re.sub(r"^add\s+(?:column\s+)?(?:if\s+not\s+exists\s+)?", "", definition, flags=re.I)
            first = column_names(text)[0]
            for key in KEY.finditer(text):
                self.check_key(path, table, self.kind_of(key), column_names(parenthesised(text, key.end())), line)
            for key in INLINE_KEY.finditer(text):
                using_index = re.match(r"\s*using\s+index", text[key.end():], re.I)
                if not using_index:
                    self.check_key(path, table, self.kind_of(key), [first], line)
            target = REFERENCES.search(text)
            if target is not None and self.tables.is_tenant(target["target"]):
                foreign = FOREIGN_KEY.search(text)
                columns = column_names(parenthesised(text, foreign.end())) if foreign else [first]
                self.check_key(path, table, f"foreign key to {target['target']}", columns, line)
                if not self.tables.is_tenant(table):
                    self.report(path, f"{table} has no tenant, so it must not refer to {target['target']}", line)

    @staticmethod
    def kind_of(key: re.Match[str]) -> str:
        return "primary key" if key["kind"].lower().startswith("primary") else "unique key"

    # Request path ------------------------------------------------------------

    def check_source(self, path: Path) -> None:
        php = read_php(path)
        if path.relative_to(self.root).as_posix() not in DIRECT_ACCESS_ALLOWED:
            for pattern, message in DIRECT_ACCESS:
                for match in pattern.finditer(php.code):
                    self.report(path, message + ", past the tenant filter", php.line(match.start()))
            for position, text in php.strings:
                if RAW_SQL.search(text):
                    self.report(path, "contains raw SQL, past the tenant filter", php.line(position))
        self.check_joins(path, php)

    def check_joins(self, path: Path, php: Php) -> None:
        joins = [(match.start(), parenthesised(php.code, match.end())) for match in JOIN_CALL.finditer(php.code)]
        for position, text in php.strings:
            if re.search(r"\bfrom\b", text, re.I):
                joins += [(position, match["target"] + " " + text) for match in DQL_JOIN.finditer(text)]
        for position, text in joins:
            if self.joins_tenant_entity(text) and f".{TENANT_FIELD}" not in text:
                self.report(
                    path, f"joins a tenant entity without a condition on {TENANT_FIELD}", php.line(position)
                )

    def joins_tenant_entity(self, text: str) -> bool:
        target = split_top_level(text)[0] if text.strip() else ""
        first = target.split()[0].strip("'\"") if target else ""
        short_names = {name.rsplit("\\", 1)[-1] for name in self.tenant_entities}
        entity = re.sub(r"::class$", "", first).rsplit("\\", 1)[-1]
        association = first.rsplit(".", 1)[-1] if "." in first else None
        return entity in short_names or association in self.tenant_associations


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parent.parent)
    violations = ShardRules(parser.parse_args().root.resolve()).check()
    for violation in violations:
        print(violation, file=sys.stderr)
    if violations:
        print(f"shard-rules: {len(violations)} violation(s), see docs/shard-ready-rules.md", file=sys.stderr)
        return 1
    print("shard-rules: the mapping, the migrations and src/ follow the shard-ready rules")
    return 0


if __name__ == "__main__":
    sys.exit(main())
