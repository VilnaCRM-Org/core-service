#!/usr/bin/env python3
"""Refuse to publish while the values of an environment hold a placeholder: `make chart-readiness`.

Usage: scripts/chart/readiness.py --env test|prod [--values FILE]

It prints names, never a value. Exit status: 0 the values are complete, 1 a placeholder is left.
"""
import argparse
import re
import sys
from pathlib import Path

import yaml

CHART = Path(__file__).resolve().parents[2] / "deploy/chart"
# The output of `kubeseal --raw` holds at least a wrapped 4096-bit key.
BLOB = re.compile(r"[A-Za-z0-9+/]{600,}={0,2}")


def findings(values):
    sealed = (values.get("sealedSecret") or {}).get("encryptedData") or {}
    if not sealed:
        return ["sealedSecret.encryptedData is empty"]
    named = {f"sealedSecret.encryptedData.{name}": value for name, value in sorted(sealed.items())}
    named["migration.encryptedDatabaseUrl"] = (values.get("migration") or {}).get("encryptedDatabaseUrl")
    return [f"{name} is no output of kubeseal --raw" for name, value in named.items()
            if not BLOB.fullmatch(str(value))]


def main():
    parser = argparse.ArgumentParser(description="Refuse to publish while a placeholder is left.")
    parser.add_argument("--env", choices=("test", "prod"), required=True)
    parser.add_argument("--values", type=Path)
    args = parser.parse_args()
    path = args.values or CHART / f"values-{args.env}.yaml"
    found = findings(yaml.safe_load(path.read_text(encoding="utf-8")))
    for line in found:
        print(f"chart-readiness: {args.env}: {line}", file=sys.stderr)
    return 1 if found else 0


if __name__ == "__main__":
    sys.exit(main())
