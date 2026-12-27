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
# After one of these a new command starts.
STARTERS = {"then", "do", "else", "if", "while", "until", "!", "{", "time", "exec", "env", "sudo"}


def commands(line: str) -> list[list[str]]:
    """Split a line of shell into its commands."""
    lexer = shlex.shlex(line, posix=True, punctuation_chars=True)
    lexer.whitespace_split = True
    try:
        words = list(lexer)
    except ValueError:  # A quote that ends on a later line.
        words = line.replace("'", " ").replace('"', " ").split()
    found: list[list[str]] = [[]]
    for word in words:
        if word in STARTERS or set(word) <= set("();&|$"):
            found.append([])
        elif found[-1] or not ASSIGNMENT.fullmatch(word):
            found[-1].append(word)
    return [command for command in found if command]


def make_targets(line: str) -> list[str]:
    """Return what `make` is asked for in one line of a workflow."""
    line = re.sub(r"\$\{\{.*?\}\}", "${{expression}}", line)
    line = re.sub(r"^\s*(?:-\s+)?run:\s*", "", line)
    if line.lstrip().startswith("#"):
        return []
    return [word for command in commands(line) if command[0] == "make"
            for word in command[1:] if not word.startswith("-") and not ASSIGNMENT.fullmatch(word)]


def workflow_targets(root: Path) -> dict[str, str]:
    """Return each target with the first place that runs it."""
    found: dict[str, str] = {}
    for path in sorted((root / ".github/workflows").glob("*.y*ml")):
        text = re.sub(r"\\\n\s*", " ", path.read_text(encoding="utf-8"))
        for line in text.splitlines():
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
