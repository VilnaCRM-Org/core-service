"""Tests of scripts/chart/seal_values.py with a kubeseal that writes down what it gets."""
import hashlib
import json
import subprocess

import pytest

from chart import seal_values

KUBESEAL = """#!/usr/bin/env python3
import json, os, sys
if "--version" in sys.argv:
    sys.exit(0)
if os.environ.get("BROKEN") == sys.argv[sys.argv.index("--name") + 1]:
    sys.exit(1)
entry = {"namespace": sys.argv[sys.argv.index("--namespace") + 1], "name": sys.argv[sys.argv.index("--name") + 1],
         "arguments": sys.argv, "value": sys.stdin.read()}
with open(os.environ["SEEN"], "a") as seen:
    seen.write(json.dumps(entry) + "\\n")
print("Ag" + entry["namespace"].replace("-", "") + entry["name"].replace("-", ""))
"""


@pytest.fixture(name="cluster")
def fixture_cluster(tmp_path, monkeypatch):
    tool = tmp_path / "bin/kubeseal"
    tool.parent.mkdir()
    tool.write_text(KUBESEAL, encoding="utf-8")
    tool.chmod(0o755)
    monkeypatch.setenv("PATH", str(tool.parent), prepend=":")
    monkeypatch.setenv("SEEN", str(tmp_path / "seen"))
    cert = tmp_path / "cert.pem"
    subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-subj", "/CN=test", "-keyout",
                    str(tmp_path / "key.pem"), "-out", str(cert)], check=True, capture_output=True)
    der = subprocess.run(["openssl", "x509", "-in", str(cert), "-outform", "DER"], check=True, capture_output=True)
    return cert, hashlib.sha256(der.stdout).hexdigest(), tmp_path / "seen"


def test_both_copies_of_a_password_come_from_one_run(cluster, capsys):
    cert, digest, seen = cluster
    assert seal_values.main(["--env", "test", "--cert", str(cert)], lambda stack: digest) == 0
    entries = [json.loads(line) for line in seen.read_text(encoding="utf-8").splitlines()]
    app, runtime, cache, owner, platform_owner, platform_runtime, acl = entries
    assert [(entry["namespace"], entry["name"]) for entry in entries] == [
        *[("core-service-test", "core-service")] * 3, ("core-service-test", "core-db-migrate"),
        ("databases", "core-login"), ("databases", "core-runtime-login"), ("valkey-test", "valkey-acl")]
    assert (platform_owner["value"], platform_runtime["value"]) == (owner["value"], runtime["value"])
    assert acl["value"] == hashlib.sha256(cache["value"].encode()).hexdigest()
    made = {entry["value"] for entry in (app, runtime, cache, owner)}
    assert len(made) == 4 and all(len(value) == 64 and value.isalnum() for value in made)
    printed = capsys.readouterr().out
    assert len(printed.splitlines()) == 9
    assert not any(value in printed or value in str(entry["arguments"]) for value in made for entry in entries)


def test_the_certificate_of_another_cluster_seals_nothing(cluster, capsys):
    cert, _, seen = cluster
    assert seal_values.main(["--env", "prod", "--cert", str(cert)], lambda stack: "0" * 64) == 2
    assert not seen.exists() and "not the certificate of this cluster" in capsys.readouterr().err


def test_a_file_with_two_certificates_seals_nothing(cluster):
    cert, digest, seen = cluster
    cert.write_text(cert.read_text(encoding="utf-8") * 2, encoding="utf-8")
    assert seal_values.main(["--env", "test", "--cert", str(cert)], lambda stack: digest) == 2
    assert not seen.exists()


def test_a_missing_file_is_refused(tmp_path):
    assert seal_values.main(["--env", "test", "--cert", str(tmp_path / "none")], lambda stack: "0" * 64) == 2


def test_half_a_set_is_never_printed(cluster, monkeypatch, capsys):
    cert, digest, _ = cluster
    monkeypatch.setenv("BROKEN", "valkey-acl")
    assert seal_values.main(["--env", "test", "--cert", str(cert)], lambda stack: digest) == 1
    assert capsys.readouterr().out == ""
