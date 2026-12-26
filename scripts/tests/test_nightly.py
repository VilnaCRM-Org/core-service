"""scripts/ci/nightly.sh with a fake `gh`, which applies the jq filter to a prepared answer and notes the other calls."""
import json
import os
import subprocess
from pathlib import Path

import pytest

SCRIPT = Path(__file__).resolve().parents[1] / "ci" / "nightly.sh"
FAKE_GH = """#!/usr/bin/env bash
if [ "$2" = repos/org/name/commits/main ]; then [ -n "$MAIN" ] && echo "$MAIN"
elif [ "${3:-}" = --jq ]; then jq -r "$4" "$ANSWER"
else echo "$*" >> "$CALLS"; fi
"""


@pytest.fixture
def nightly(tmp_path):
    def run(answer, *arguments, event="schedule", main="abc", attempt="1"):
        (tmp_path / "gh").write_text(FAKE_GH, encoding="utf-8")
        (tmp_path / "gh").chmod(0o755)
        (tmp_path / "answer").write_text(json.dumps(answer), encoding="utf-8")
        calls = tmp_path / "calls"
        calls.write_text("", encoding="utf-8")
        environment = {
            "PATH": f"{tmp_path}:{os.environ['PATH']}", "ANSWER": str(tmp_path / "answer"), "CALLS": str(calls),
            "GITHUB_REPOSITORY": "org/name", "GITHUB_REF_NAME": "main", "GITHUB_SHA": "abc", "GITHUB_RUN_ID": "7",
            "GITHUB_SERVER_URL": "https://github.com", "GITHUB_EVENT_NAME": event,
            "GITHUB_RUN_ATTEMPT": attempt, "MAIN": main,
        }
        done = subprocess.run([str(SCRIPT), *arguments], env=environment, capture_output=True, text=True)
        return done.returncode, done.stdout.strip(), calls.read_text(encoding="utf-8")

    return run


@pytest.mark.parametrize(
    ("runs", "event", "expected"),
    [
        ([{"conclusion": "success", "head_sha": "abc"}], "schedule", "run=false"),
        ([{"conclusion": "success", "head_sha": "abc"}], "workflow_dispatch", "run=true"),
        ([{"conclusion": "failure", "head_sha": "abc"}], "schedule", "run=true"),
        ([{"conclusion": "success", "head_sha": "old"}], "schedule", "run=true"),
        ([], "schedule", "run=true"),
        # A new attempt of an old run failed after a night that skipped the tests.
        (
            [
                {"conclusion": "success", "head_sha": "abc", "run_started_at": "2026-12-27T21:30:00Z"},
                {"conclusion": "failure", "head_sha": "abc", "run_started_at": "2026-12-28T09:00:00Z"},
            ],
            "schedule",
            "run=true",
        ),
    ],
)
def test_skips_only_a_commit_that_was_green(nightly, runs, event, expected):
    assert nightly({"workflow_runs": runs}, "changes", event=event)[:2] == (0, expected)


def test_runs_the_tests_when_github_gives_no_answer(nightly):
    assert nightly("not a list of runs", "changes")[:2] == (0, "run=true")


def test_a_failure_opens_one_issue(nightly):
    status, output, calls = nightly([{"number": 3, "title": "Another"}], "report", "Bats=failure", "Infection=success")
    assert (status, output) == (0, "nightly: opened an issue")
    assert "api repos/org/name/issues -f title=The nightly run failed" in calls
    assert "https://github.com/org/name/actions/runs/7" in calls
    assert "- Bats: failure" in calls
    assert "Infection" not in calls


def test_a_second_failure_updates_the_open_issue(nightly):
    status, output, calls = nightly([{"number": 5, "title": "The nightly run failed"}], "report", "Bats=skipped")
    assert (status, output) == (0, "nightly: updated issue 5")
    assert "issues/5/comments" in calls


def test_a_green_run_closes_the_issue(nightly):
    status, output, calls = nightly([{"number": 5, "title": "The nightly run failed"}], "report", "Bats=success")
    assert (status, output) == (0, "nightly: closed issue 5")
    assert "api -X PATCH repos/org/name/issues/5 -f state=closed" in calls


@pytest.mark.parametrize("result", ["Bats=success", "Bats=failure"])
def test_a_new_attempt_of_an_old_commit_leaves_the_issue(nightly, result):
    answer = [{"number": 5, "title": "The nightly run failed"}]
    status, output, calls = nightly(answer, "report", result, main="new", attempt="2")
    assert (status, output, calls) == (0, "nightly: an old commit, the issue stays as it is", "")


def test_a_new_attempt_fails_when_github_does_not_name_main(nightly):
    status, output, calls = nightly([], "report", "Bats=failure", main="", attempt="2")
    assert (status, output, calls) == (1, "", "")


@pytest.mark.parametrize(("main", "attempt"), [("new", "1"), ("abc", "2")])
def test_a_first_run_and_a_new_attempt_on_main_report(nightly, main, attempt):
    answer = [{"number": 5, "title": "The nightly run failed"}]
    assert nightly(answer, "report", "Bats=success", main=main, attempt=attempt)[1] == "nightly: closed issue 5"


def test_a_green_run_without_an_issue_changes_nothing(nightly):
    assert nightly([], "report", "Bats=success") == (0, "nightly: green", "")


@pytest.mark.parametrize("arguments", [(), ("report",)])
def test_wrong_usage_fails(nightly, arguments):
    assert nightly([], *arguments)[0] == 2
