"""Tests of scripts/dev_token.py: the token carries what the service checks, and the key stays private."""
import base64
import json
import subprocess

import dev_token


def decoded(part):
    return base64.urlsafe_b64decode(part + "=" * (-len(part) % 4))


def test_the_token_is_signed_by_the_local_key(tmp_path):
    private = dev_token.ensure_key(tmp_path / "jwt")
    header, payload, signature = dev_token.token(private, ["ROLE_USER"]).split(".")
    public, signed = tmp_path / "public.pem", tmp_path / "signature"
    public.write_bytes(dev_token.openssl("rsa", "-in", str(private), "-pubout"))
    signed.write_bytes(decoded(signature))
    subprocess.run(["openssl", "dgst", "-sha256", "-verify", str(public), "-signature", str(signed)],
                   input=f"{header}.{payload}".encode(), check=True)
    claims = json.loads(decoded(payload))
    assert json.loads(decoded(header))["alg"] == "RS256"
    assert (claims["iss"], claims["aud"]) == ("vilnacrm-user-service", "vilnacrm-api")
    assert claims["roles"] == ["ROLE_USER"]
    assert claims["exp"] - claims["iat"] == dev_token.LIFETIME_SECONDS


def test_the_key_is_kept_and_the_key_set_holds_its_public_half_only(tmp_path):
    private = dev_token.ensure_key(tmp_path)
    before = private.read_bytes(), (tmp_path / "keyset.json").read_bytes()
    (tmp_path / "keyset.json").unlink()
    dev_token.ensure_key(tmp_path)
    assert (private.read_bytes(), (tmp_path / "keyset.json").read_bytes()) == before
    assert private.stat().st_mode & 0o777 == 0o600
    [key] = json.loads((tmp_path / "keyset.json").read_text(encoding="utf-8"))["keys"]
    assert set(key) == {"kty", "use", "alg", "n", "e"}
    environment = (tmp_path / "keyset.env").read_text(encoding="utf-8")
    assert environment == f"JWT_PUBLIC_KEYSET='{json.dumps({'keys': [key]})}'\n"
