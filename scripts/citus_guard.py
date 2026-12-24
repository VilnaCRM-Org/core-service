#!/usr/bin/env python3
"""Distribute the migrated schema on a one-node Citus cluster.

Usage: citus_guard.py --tables FILE [--expect-failures FILE] -- PSQL_COMMAND...

PSQL_COMMAND runs psql against the migrated database and reads SQL from stdin.
Reference tables go first: a foreign key of a distributed table needs its target
to be a reference table already. With --expect-failures the listed tables must
fail with the listed text, and nothing else may fail.
"""

from __future__ import annotations

import argparse
import json
import subprocess
import sys
from pathlib import Path

DISTRIBUTE = {
    "reference": "SELECT create_reference_table('{table}');",
    "distributed": "SELECT create_distributed_table('{table}', 'tenant_id');",
}
LIST_TABLES = "SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename;"


class Database:
    def __init__(self, command: list[str]) -> None:
        self.command = [*command, "--no-psqlrc", "--quiet", "--tuples-only", "--no-align", "--set=ON_ERROR_STOP=1"]

    def run(self, sql: str) -> subprocess.CompletedProcess[str]:
        return subprocess.run(self.command, input=sql, capture_output=True, text=True, check=False)


def guard(database: Database, kinds: dict[str, list[str]]) -> dict[str, str]:
    """Return the problem of every table that cannot be distributed."""
    listing = database.run(LIST_TABLES)
    if listing.returncode != 0:
        raise RuntimeError(f"cannot list the tables: {listing.stderr.strip()}")
    existing = set(listing.stdout.split())
    listed = {table for tables in kinds.values() for table in tables}
    problems = {table: "is not in the table list" for table in existing - listed}
    problems |= {table: "is in the table list, but no migration creates it" for table in listed - existing}
    for kind, statement in DISTRIBUTE.items():
        for table in kinds.get(kind, []):
            if table in problems:
                continue
            result = database.run(statement.format(table=table))
            if result.returncode != 0:
                problems[table] = result.stderr.strip()
            else:
                print(f"citus-guard: {table} is a {kind} table")
    return problems


def compare(problems: dict[str, str], expected: dict[str, str]) -> list[str]:
    errors = [f"{table}: {text}" for table, text in sorted(problems.items()) if table not in expected]
    for table, text in sorted(expected.items()):
        if table not in problems:
            errors.append(f"{table}: should fail, but it passed")
        elif text not in problems[table]:
            errors.append(f"{table}: should fail with '{text}', but it failed with: {problems[table]}")
        else:
            print(f"citus-guard: {table} fails as expected: {problems[table].splitlines()[0]}")
    return errors


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--tables", type=Path, required=True)
    parser.add_argument("--expect-failures", type=Path)
    parser.add_argument("psql", nargs="+")
    arguments = parser.parse_args()
    kinds = json.loads(arguments.tables.read_text(encoding="utf-8"))
    expected = json.loads(arguments.expect_failures.read_text(encoding="utf-8")) if arguments.expect_failures else {}
    errors = compare(guard(Database(arguments.psql), kinds), expected)
    for error in errors:
        print(f"citus-guard: {error}", file=sys.stderr)
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
