#!/usr/bin/env python3
"""Fail while a security blocker of core-service is open: `make security-blockers-guard`.

The list is deploy/security-blockers.json. Promotion to production and exposure of the service need this guard to pass
(story S15.1, docs/security-blockers.md). It is no part of `make ci`: an open blocker must not stop unrelated work.

It fails closed. An answer that is missing, malformed or about another issue counts as an open blocker.

Usage: security_blockers_guard.py [--list FILE] [--fixture FILE]
  --fixture  a JSON object {"<issue number>": <answer of the GitHub issues API>} that replaces the network, for tests

Exit status: 0 every blocker is closed; 1 a blocker is open or its state is unknown; 2 the list is unusable.
"""
import argparse
import json
import os
import re
import sys
import urllib.error
import urllib.request
from pathlib import Path

DEFAULT_LIST = Path(__file__).resolve().parents[1] / "deploy/security-blockers.json"
API = "https://api.github.com/repos/{repository}/issues/{issue}"
REPOSITORY = re.compile(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+")
TIMEOUT_SECONDS = 15


class InvalidList(Exception):
    """The list of blockers cannot be used."""


def is_issue_number(value):
    return isinstance(value, int) and not isinstance(value, bool) and value > 0


def load_blockers(path):
    """The repository and its blockers as (issue, summary) pairs."""
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
        repository = data["repository"]
        blockers = [(entry["issue"], entry["summary"]) for entry in data["blockers"]]
    except (OSError, ValueError, KeyError, TypeError) as error:
        raise InvalidList(f"cannot read {path}: {error!r}") from error
    if not isinstance(repository, str) or not REPOSITORY.fullmatch(repository):
        raise InvalidList("repository must have the form owner/name")
    if not blockers:
        raise InvalidList("the list is empty: remove the guard on purpose, not by emptying its list")
    issues = [issue for issue, _ in blockers]
    if not all(is_issue_number(issue) for issue in issues) or len(set(issues)) != len(issues):
        raise InvalidList("every issue must be a positive number and appear once")
    return repository, blockers


def fetch_from_github(repository, issue):
    request = urllib.request.Request(API.format(repository=repository, issue=issue))
    request.add_header("Accept", "application/vnd.github+json")
    token = os.environ.get("GITHUB_TOKEN") or os.environ.get("GH_TOKEN")
    if token:
        request.add_header("Authorization", f"Bearer {token}")
    with urllib.request.urlopen(request, timeout=TIMEOUT_SECONDS) as response:
        return json.load(response)


def state_of(fetch, repository, issue):
    """'closed', 'open' or a text that says why the state is unknown."""
    try:
        answer = fetch(repository, issue)
    except (OSError, ValueError, KeyError) as error:
        return f"unknown ({type(error).__name__})"
    if not isinstance(answer, dict) or answer.get("number") != issue:
        return "unknown (the answer is about another issue)"
    if answer.get("state") not in {"open", "closed"}:
        return "unknown (the answer has no state)"
    if answer["state"] == "closed" and answer.get("state_reason") != "completed":
        return "closed without a fix (state_reason is not completed)"
    return answer["state"]


def main(argv=None):
    parser = argparse.ArgumentParser(description="Fail while a security blocker is open.")
    parser.add_argument("--list", type=Path, default=DEFAULT_LIST)
    parser.add_argument("--fixture", type=Path)
    options = parser.parse_args(argv)
    try:
        repository, blockers = load_blockers(options.list)
    except InvalidList as error:
        print(f"security-blockers-guard: {error}", file=sys.stderr)
        return 2
    fetch = fetch_from_github
    if options.fixture:
        answers = json.loads(options.fixture.read_text(encoding="utf-8"))
        fetch = lambda _, issue: answers[str(issue)]  # noqa: E731
    left = 0
    for issue, summary in blockers:
        state = state_of(fetch, repository, issue)
        left += state != "closed"
        print(f"security-blockers-guard: {repository}#{issue} {state}: {summary}")
    if left:
        print(f"security-blockers-guard: {left} of {len(blockers)} blockers are not closed", file=sys.stderr)
        return 1
    print("security-blockers-guard: every blocker is closed")
    return 0


if __name__ == "__main__":
    sys.exit(main())
