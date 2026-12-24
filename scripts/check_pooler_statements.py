#!/usr/bin/env python3
"""Read a PostgreSQL statement log from stdin and reject session state.

PgBouncer in transaction mode gives a server connection to a client for one
transaction only. What a client sets for its session would stay behind for the
next client, so the application must not send such statements. The one exception
is SET NAMES, which the driver sends on connect: PgBouncer tracks the client
encoding and restores it for each client.
"""

from __future__ import annotations

import re
import sys

STATEMENT = re.compile(r"LOG:\s+(?:execute [^:]+|statement): (?P<sql>.*)")
SESSION_STATE = re.compile(
    r"^\s*(?:SET\s+(?!NAMES\s+'utf8'\s*$|LOCAL\b|TRANSACTION\b|CONSTRAINTS\b)|RESET\s|LISTEN\s|UNLISTEN\s|PREPARE\s"
    r"|CREATE\s+(?:LOCAL\s+|GLOBAL\s+)?TEMP|DECLARE\s.+\sWITH\s+HOLD\b|LOAD\s)"
    r"|\bpg_(?:try_)?advisory_(?:lock|unlock)|\bset_config\s*\([^)]*,\s*false\s*\)",
    re.IGNORECASE,
)


def main() -> int:
    statements = [match["sql"] for match in map(STATEMENT.search, sys.stdin) if match]
    if not any(re.search(r"\bcustomers\b", sql) for sql in statements):
        print("pooler: the log shows no statement of the tests, so it proves nothing", file=sys.stderr)
        return 1
    stateful = sorted({sql.strip() for sql in statements if SESSION_STATE.search(sql)})
    for sql in stateful:
        print(f"pooler: keeps session state: {sql}", file=sys.stderr)
    if stateful:
        return 1
    print(f"pooler: {len(statements)} statements, none keeps session state")
    return 0


if __name__ == "__main__":
    sys.exit(main())
