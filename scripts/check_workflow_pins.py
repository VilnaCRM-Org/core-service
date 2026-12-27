#!/usr/bin/env python3
"""Check how the workflows name the reusable workflows and actions of VilnaCRM-Org: `make pin-check`.

Each needs a full commit SHA and its release in a comment, `@<sha> # v0.83.0`: a branch or a tag can
move, and Dependabot updates both parts together. Exit status: 0 clean, 1 findings.
"""

from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

USES = re.compile(r"""(?:^|[\s{,-])["']?uses["']?\s*:\s*(?P<value>.*)$""")
OURS = re.compile(r"""["']?VilnaCRM-Org/""", re.I)
PINNED = re.compile(r"""(?P<quote>["']?)VilnaCRM-Org/[\w./-]+@[0-9a-f]{40}(?P=quote) # v\d+\.\d+\.\d+""", re.I)


def problem(line: str) -> str | None:
    """Say what is wrong with one line of a workflow, if anything is."""
    if line.lstrip().startswith("#"):
        return None
    match = USES.search(line)
    if match is None:
        return None
    value = match["value"].strip()
    if not value or value[0] in "|>&*!#" or "\\" in value:
        return "write the value of `uses` on its line and without escapes, so that this check can read it"
    if OURS.match(value) and not PINNED.fullmatch(value):
        return f"pin it as @<40-digit commit SHA> # vX.Y.Z: {value}"
    return None


def check(root: Path) -> list[str]:
    files = sorted(path for path in (root / ".github").rglob("*.y*ml") if path.suffix in {".yml", ".yaml"})
    files = [path for path in files if path.relative_to(root).parts[1] in {"workflows", "actions"}]
    if not files:
        return [".github/workflows: no workflow found, so nothing was checked"]
    return [f"{path.relative_to(root).as_posix()}:{number}: {found}"
            for path in files
            for number, line in enumerate(path.read_text(encoding="utf-8").splitlines(), 1)
            if (found := problem(line)) is not None]


def main() -> int:
    parser = argparse.ArgumentParser(description="Check the pins of the workflows of VilnaCRM-Org.")
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parents[1])
    problems = check(parser.parse_args().root.resolve())
    for line in problems:
        print(f"pin-check: {line}", file=sys.stderr)
    if not problems:
        print("pin-check: every workflow of VilnaCRM-Org is pinned by commit")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
