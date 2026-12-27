"""A release leaves composer.lock with the hash that Composer itself would write."""
import json
import re
import shutil
import subprocess
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / "scripts/update_lock_hash.js"
LOCK = '{\n    "_readme": [],\n    "content-hash": "00000000000000000000000000000000",\n    "packages": []\n}\n'
# Escapes, empty objects, null and the platform: `composer update` 2 wrote the expected hash.
COMPOSER_JSON = r"""{
  "name": "vilna/test",
  "version": "1.2.3",
  "description": "Not a part of the hash",
  "require": { "php": ">=8.1" },
  "require-dev": {},
  "repositories": [{ "packagist.org": false }],
  "extra": { "text": "Łódź 😀 \"a/b\" \t\u007f\u2028", "none": null, "list": [], "deep": { "empty": {} } },
  "config": { "platform": { "php": "8.4.0" }, "sort-packages": true },
  "minimum-stability": "stable",
  "prefer-stable": true
}
"""
HASH = "60f0c99fd6c09a16fe4b350d11d36aec"


def update(folder):
    return subprocess.run(
        ["node", "-e", f"require({json.dumps(str(SCRIPT))}).preCommit({{version: '1.0.0'}})"],
        cwd=folder, capture_output=True, text=True, check=False,
    )


def test_the_hash_is_the_one_of_composer(tmp_path):
    (tmp_path / "composer.json").write_text(COMPOSER_JSON, encoding="utf-8")
    (tmp_path / "composer.lock").write_text(LOCK, encoding="utf-8")
    assert update(tmp_path).returncode == 0
    assert (tmp_path / "composer.lock").read_text(encoding="utf-8") == LOCK.replace("0" * 32, HASH)


def test_the_lock_file_of_this_repository_is_up_to_date(tmp_path):
    for name in ("composer.json", "composer.lock"):
        shutil.copy(ROOT / name, tmp_path)
    assert update(tmp_path).returncode == 0
    assert (tmp_path / "composer.lock").read_bytes() == (ROOT / "composer.lock").read_bytes()


def test_a_new_version_changes_only_the_hash(tmp_path):
    lock = (ROOT / "composer.lock").read_text(encoding="utf-8")
    composer = json.loads((ROOT / "composer.json").read_text(encoding="utf-8"))
    (tmp_path / "composer.json").write_text(json.dumps({**composer, "version": "99.0.0"}), encoding="utf-8")
    (tmp_path / "composer.lock").write_text(lock, encoding="utf-8")
    assert update(tmp_path).returncode == 0
    changed = [
        new for old, new in zip(lock.split("\n"), (tmp_path / "composer.lock").read_text(encoding="utf-8").split("\n"))
        if old != new
    ]
    assert len(changed) == 1 and re.fullmatch(r' {4}"content-hash": "[0-9a-f]{32}",', changed[0])


def test_a_lock_file_without_a_hash_stops_the_release(tmp_path):
    (tmp_path / "composer.json").write_text("{}", encoding="utf-8")
    (tmp_path / "composer.lock").write_text("{}", encoding="utf-8")
    result = update(tmp_path)
    assert result.returncode != 0 and "composer.lock has no content-hash." in result.stderr
