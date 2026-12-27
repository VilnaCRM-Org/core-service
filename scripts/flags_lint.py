#!/usr/bin/env python3
"""Check the feature flags in deploy/flags (story S15.5, docs/feature-flags.md).

One broken file stops the updates of all services in the relay, so an unknown key is an error too. Every flag is off by
default, and a flag that src/ names must exist in both environments.

Targeting rules and rollouts are refused until the guard of story S15.8 can check their steps.

Usage: flags_lint.py [--root DIR]
Exit status: 0 no problem; 1 a problem, or a file that cannot be read.
"""
import argparse
import re
import sys
from pathlib import Path

import yaml

ENVIRONMENTS = ("test", "prod")
NAME = re.compile(r"core-service\.[a-z0-9]+(-[a-z0-9]+)*")
REFERENCE = re.compile(r"['\"](core-service\.[^'\"\s/]+)['\"]")
OFF = {
    "codeDefault": False,
    "variations": {"on": True, "off": False},
    "defaultRule": {"variation": "off"},
}


class UniqueKeyLoader(yaml.SafeLoader):
    """YAML keeps the last of two equal keys without a word."""

    def construct_mapping(self, node, deep=False):
        keys = [self.construct_object(key, deep=True) for key, _ in node.value]
        repeated = {str(key) for key in keys if keys.count(key) > 1}
        if repeated:
            raise yaml.YAMLError(f"repeated keys: {', '.join(sorted(repeated))}")
        return super().construct_mapping(node, deep)


def identical(actual, expected):
    """Compare with the types: in Python 1 equals True, for the relay it does not."""
    return repr(actual) == repr(expected) if not isinstance(expected, dict) else (
        isinstance(actual, dict)
        and actual.keys() == expected.keys()
        and all(identical(actual[key], value) for key, value in expected.items())
    )


def flag_problems(name, flag):
    if not isinstance(name, str) or not NAME.fullmatch(name):
        yield f"{name}: the name is not core-service.<lower-case-words>"
    if not isinstance(flag, dict):
        yield f"{name}: is not a mapping"
        return
    for key, value in OFF.items():
        if not identical(flag.get(key), value):
            yield f"{name}: {key} must be {value}"
    if not isinstance(flag.get("disable", False), bool):
        yield f"{name}: disable must be true or false"
    for key in sorted(map(str, flag.keys() - OFF.keys() - {"disable"})):
        yield f"{name}: {key} is not allowed"


def references(root):
    """The flags that the code asks for, with one file for each."""
    return {
        name: path.relative_to(root)
        for path in sorted((root / "src").rglob("*.php"))
        for name in REFERENCE.findall(path.read_text(encoding="utf-8"))
    }


def problems(root):
    used = references(root)
    for environment in ENVIRONMENTS:
        file = f"deploy/flags/{environment}.yaml"
        try:
            flags = yaml.load((root / file).read_text(encoding="utf-8"), UniqueKeyLoader)
        except (OSError, ValueError, yaml.YAMLError) as error:
            yield f"{file}: {error}"
            continue
        if not isinstance(flags, dict):
            yield f"{file}: is not a mapping of flags"
            continue
        for name, flag in flags.items():
            yield from (f"{file}: {problem}" for problem in flag_problems(name, flag))
        for name in sorted(used.keys() - flags.keys()):
            yield f"{file}: {name} is missing, but {used[name]} uses it"


def main():
    parser = argparse.ArgumentParser(description="Check the feature flags in deploy/flags.")
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parents[1])
    found = list(problems(parser.parse_args().root))
    print("\n".join(found) if found else "The feature flags are valid.")
    return 1 if found else 0


if __name__ == "__main__":
    sys.exit(main())
