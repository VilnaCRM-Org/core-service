#!/usr/bin/env python3
"""Check that the release gate runs what the workflows run: `make ci-lanes-check`.

1. A target that a workflow runs is in `make ci`, in `make ci-release` or in the list of exemptions.
2. An exemption has a reason and is still needed.
3. `make ci-release` keeps every target of its committed list.
4. The table of the lanes in docs/testing.md names only targets that exist.

It reads the files as text and needs only the standard library. Exit status: 0 clean, 1 findings.
"""

from __future__ import annotations

import argparse
import re
import shlex
import sys
from pathlib import Path

FIXTURES = Path("tests/CLI/bats/fixtures")
EXEMPT = FIXTURES / "ci-release-exempt-targets.txt"
REQUIRED = FIXTURES / "ci-release-targets.txt"
TABLE = "## CI Lanes and Their Release Equivalents"
TARGET = re.compile(r"[a-z0-9][a-z0-9_-]*")
ASSIGNMENT = re.compile(r"\w+[:+?]?=.*", re.S)
REDIRECTION = re.compile(r"""\d*(?:>>|>&|<<<|&>|>|<)\s*(?:"[^"]*"|'[^']*'|[^\s;|&)"']+)""")
# A line of YAML that is no step, such as a name.
OTHER_KEY = re.compile(r"\s*(?:-\s+)?(?!run\s*:)[\w-]+\s*:\s")
FLOW_STEP = re.compile(r"^\s*-\s*\{.*?\brun\s*:\s*")
QUOTED = re.compile(r"""\s*(["'])(.*)\1\s*(?:#.*)?""")
SUBSHELL = re.compile(r"\$\(([^()]*)\)")
KEYWORDS = {"if", "then", "elif", "else", "while", "until", "do", "!"}
WRAPPERS = {"command", "env", "exec", "nice", "sudo", "time", "timeout"}
OPTIONS_WITH_VALUE = {"-C", "-f", "-I", "-o", "-W", "--directory", "--file"}


def commands(line: str) -> list[list[str]]:
    """Split a line of shell into its commands."""
    lexer = shlex.shlex(REDIRECTION.sub(" ", line), posix=True, punctuation_chars=True)
    lexer.whitespace_split = True
    try:
        words = list(lexer)
    except ValueError:  # A quote that ends on a later line.
        words = line.replace("'", " ").replace('"', " ").split()
    found: list[list[str]] = [[]]
    for word in words:
        if word in KEYWORDS or set(word) <= set("();&|{}"):
            found.append([])
        else:
            found[-1].append(word)
    return [command for command in found if command]


def targets_of(command: list[str]) -> list[str]:
    """Return what one command asks `make` for, also behind a wrapper or in `bash -c`."""
    if command[0].rsplit("/", 1)[-1] in {"bash", "sh"} and "-c" in command[:-1]:
        return shell_targets(command[command.index("-c") + 1])
    words = iter(command)
    for word in words:
        if word.rsplit("/", 1)[-1] == "make":
            break
        if word not in WRAPPERS and word[0] not in "-0123456789" and not ASSIGNMENT.fullmatch(word):
            return []
    found = []
    for word in words:
        if word in OPTIONS_WITH_VALUE:
            next(words, None)
        elif not word.startswith("-") and not word.isdigit() and not ASSIGNMENT.fullmatch(word):
            found.append(word)
    return found


def shell_targets(text: str) -> list[str]:
    parts = [*SUBSHELL.findall(text), SUBSHELL.sub("output", text)]
    return [target for part in parts for command in commands(part) for target in targets_of(command)]


def make_targets(line: str) -> list[str]:
    """Return what `make` is asked for in one line of a workflow."""
    line = re.sub(r"\$\{\{.*?\}\}", "expression.of.the.workflow", line)
    line = FLOW_STEP.sub("", line)
    if line.lstrip().startswith("#") or OTHER_KEY.match(line):
        return []
    text = re.sub(r"^\s*(?:-\s+)?run\s*:\s*", "", line)
    quoted = QUOTED.fullmatch(text)
    return shell_targets(quoted[2] if quoted else text)


def logical_lines(text: str) -> list[str]:
    """Join what YAML or the shell reads as one line: a folded `run`, and a backslash at the end."""
    lines: list[str] = []
    column = None
    for line in re.sub(r"\\\n\s*", " ", text).splitlines():
        if column is not None and (not line.strip() or len(line) - len(line.lstrip()) > column):
            lines[-1] += " " + line.strip()
            continue
        run = re.match(r"\s*(?:-\s+)?(?=run\s*:\s*[^\s|])", line)
        column = run.end() if run else None
        lines.append(re.sub(r"(run\s*:\s*)>[-+0-9]*\s*(?:#.*)?$", r"\1", line) if run else line)
    return lines


def workflow_targets(root: Path) -> dict[str, str]:
    """Return each target with the first place that runs it."""
    found: dict[str, str] = {}
    for path in sorted((root / ".github/workflows").glob("*.y*ml")):
        for line in logical_lines(path.read_text(encoding="utf-8")):
            for target in make_targets(line):
                found.setdefault(target, path.name)
    return found


def entries(path: Path) -> dict[str, str]:
    """Read `target # reason` lines; a line that is only a comment is skipped."""
    lines = [line.partition("#") for line in path.read_text(encoding="utf-8").splitlines()]
    return {name.strip(): reason.strip() for name, _, reason in lines if name.strip()}


def recipe(makefile: str, target: str) -> str:
    match = re.search(rf"^{re.escape(target)}:.*\n((?:\t.*\n|\n)*)", makefile, re.M)
    return match[1] if match else ""


def release_targets(makefile: str) -> set[str]:
    match = re.search(r"^CI_RELEASE_TARGETS\s*:?=((?:.*\\\n)*.*)$", makefile, re.M)
    return set(match[1].replace("\\\n", " ").split()) if match else set()


def lane_table(text: str) -> list[str]:
    section = text.partition(TABLE + "\n")[2].partition("\n## ")[0]
    return re.findall(r"`make ([^`\s]+)", "\n".join(line for line in section.splitlines() if line.startswith("|")))


def check(root: Path) -> list[str]:
    makefile = (root / "Makefile").read_text(encoding="utf-8")
    defined = set(re.findall(r"^([a-z0-9][a-z0-9_-]*):(?!=)", makefile, re.M))
    ran = workflow_targets(root)
    in_ci = set(re.findall(r"\bmake ([a-z0-9_-]+)", recipe(makefile, "ci")))
    in_release = release_targets(makefile)
    exempt, required = entries(root / EXEMPT), entries(root / REQUIRED)
    problems = []
    if "ci" not in in_release or "$(CI_RELEASE_TARGETS)" not in recipe(makefile, "ci-release"):
        problems.append("Makefile: ci-release must run `ci` and the rest of CI_RELEASE_TARGETS")
    for target, place in sorted(ran.items()):
        if not TARGET.fullmatch(target):
            problems.append(f"{place}: name the make target literally, so that this check can read it: {target}")
        elif target not in in_ci | in_release | set(exempt):
            problems.append(f"{place}: `make {target}` is not in ci, not in ci-release and not in {EXEMPT.name}")
    for target, reason in exempt.items():
        if not reason:
            problems.append(f"{EXEMPT.name}: {target} has no reason")
        if target not in ran or target in in_ci | in_release:
            problems.append(f"{EXEMPT.name}: {target} needs no exemption, remove the line")
    problems += [f"Makefile: ci-release lost `{target}`" for target in required if target not in in_release]
    problems += [f"{REQUIRED.name}: add `{target}`, which ci-release runs"
                 for target in sorted(in_release - set(required))]
    lanes = lane_table((root / "docs/testing.md").read_text(encoding="utf-8"))
    if not lanes:
        problems.append(f"docs/testing.md: the table below `{TABLE}` is missing")
    named = {"docs/testing.md": lanes, "Makefile: ci-release": sorted(in_release)}
    problems += [f"{place}: `make {target}` does not exist"
                 for place, targets in named.items() for target in targets if target not in defined]
    return problems


def main() -> int:
    parser = argparse.ArgumentParser(description="Compare the workflows with the release gate.")
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parents[1])
    problems = check(parser.parse_args().root.resolve())
    for line in problems:
        print(f"ci-lanes-check: {line}", file=sys.stderr)
    if not problems:
        print("ci-lanes-check: the release gate covers every target of the workflows")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
