import io
import json
import urllib.error

import pytest
import security_blockers_guard as guard


def write(path, data):
    path.write_text(json.dumps(data), encoding="utf-8")
    return str(path)


def blockers(*issues, repository="org/name"):
    return {"repository": repository, "blockers": [{"issue": issue, "summary": f"s{issue}"} for issue in issues]}


def closed(issue):
    return {"number": issue, "state": "closed", "state_reason": "completed"}


def run(tmp_path, answers, issues=(1, 2)):
    return guard.main(
        ["--list", write(tmp_path / "list.json", blockers(*issues)), "--fixture", write(tmp_path / "f.json", answers)]
    )


def test_passes_when_every_blocker_is_closed(tmp_path, capsys):
    assert run(tmp_path, {"1": closed(1), "2": closed(2)}) == 0
    assert "every blocker is closed" in capsys.readouterr().out


@pytest.mark.parametrize(
    ("answer", "reason"),
    [
        ({"number": 2, "state": "open"}, "#2 open"),
        ({"number": 2, "state": "closed", "state_reason": "not_planned"}, "closed without a fix"),
        ({"number": 3, "state": "closed", "state_reason": "completed"}, "another issue"),
        ({"number": 2}, "no state"),
        ([], "another issue"),
    ],
)
def test_one_unsettled_blocker_fails(tmp_path, capsys, answer, reason):
    assert run(tmp_path, {"1": closed(1), "2": answer}) == 1
    output = capsys.readouterr()
    assert reason in output.out
    assert "1 of 2 blockers are not closed" in output.err


def test_a_missing_answer_fails(tmp_path, capsys):
    assert run(tmp_path, {"1": closed(1)}) == 1
    assert "unknown (KeyError)" in capsys.readouterr().out


@pytest.mark.parametrize(
    "data",
    [
        {"repository": "org/name", "blockers": []},
        {"repository": "org/name"},
        blockers(1, 1),
        blockers(0),
        blockers(True),
        blockers("1"),
        blockers(1, repository="not a repository"),
        blockers(1, repository=None),
        [],
    ],
)
def test_an_unusable_list_is_an_error(tmp_path, data):
    assert guard.main(["--list", write(tmp_path / "list.json", data)]) == 2


def test_a_missing_list_is_an_error(tmp_path):
    assert guard.main(["--list", str(tmp_path / "none.json")]) == 2


def test_asks_the_issues_api_with_the_token(tmp_path, monkeypatch):
    seen = []

    def urlopen(request, timeout):
        seen.append((request.full_url, request.get_header("Authorization"), timeout))
        return io.BytesIO(json.dumps(closed(7)).encode())

    monkeypatch.setattr(guard.urllib.request, "urlopen", urlopen)
    monkeypatch.setenv("GITHUB_TOKEN", "t")
    assert guard.main(["--list", write(tmp_path / "list.json", blockers(7))]) == 0
    assert seen == [("https://api.github.com/repos/org/name/issues/7", "Bearer t", guard.TIMEOUT_SECONDS)]


def test_an_unreachable_api_fails_closed(tmp_path, monkeypatch, capsys):
    def urlopen(request, timeout):
        assert request.get_header("Authorization") is None
        raise urllib.error.URLError("down")

    monkeypatch.setattr(guard.urllib.request, "urlopen", urlopen)
    monkeypatch.delenv("GITHUB_TOKEN", raising=False)
    monkeypatch.delenv("GH_TOKEN", raising=False)
    assert guard.main(["--list", write(tmp_path / "list.json", blockers(7))]) == 1
    assert "unknown (URLError)" in capsys.readouterr().out


def test_the_committed_list_names_the_five_blockers_of_the_epic():
    repository, entries = guard.load_blockers(guard.DEFAULT_LIST)
    assert repository == "VilnaCRM-Org/core-service"
    assert [issue for issue, _ in entries] == [330, 332, 335, 343, 344]
