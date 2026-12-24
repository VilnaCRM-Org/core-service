#!/usr/bin/env python3
"""Print an access token for the local stack: scripts/dev_token.py [role ...] (default ROLE_ADMIN).

The first run writes a key pair to .jwt, which git and the image ignore. The dev and test environments accept its
tokens. A cluster has the public key of user-service instead, so a token from here is worth nothing there.

  --key-only  write the key pair and print no token
"""
import argparse
import base64
import json
import os
import subprocess
import time
import uuid
from pathlib import Path

DIRECTORY = Path(__file__).resolve().parents[1] / ".jwt"
LIFETIME_SECONDS = 3600


def base64url(data):
    return base64.urlsafe_b64encode(data).rstrip(b"=").decode()


def openssl(*arguments, data=None):
    return subprocess.run(["openssl", *arguments], input=data, stdout=subprocess.PIPE, check=True).stdout


def ensure_key(directory):
    """The private key, with its public half beside it: a JSON Web Key Set, plain and for docker-compose.prod.yml.

    An existing private key stays, because a running service knows only its public half.
    """
    private = directory / "private.pem"
    if not private.exists():
        pem = openssl("genrsa", "2048")
        directory.mkdir(parents=True, exist_ok=True)
        with os.fdopen(os.open(private, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), "wb") as file:
            file.write(pem)
    keyset, environment = directory / "keyset.json", directory / "keyset.env"
    if not (keyset.exists() and environment.exists()):
        modulus = openssl("rsa", "-in", str(private), "-noout", "-modulus").decode().strip().split("=")[1]
        key = {"kty": "RSA", "use": "sig", "alg": "RS256", "n": base64url(bytes.fromhex(modulus)), "e": "AQAB"}
        content = json.dumps({"keys": [key]})
        keyset.write_text(content, encoding="utf-8")
        environment.write_text(f"JWT_PUBLIC_KEYSET='{content}'\n", encoding="utf-8")
    return private


def token(private, roles):
    now = int(time.time())
    claims = {
        "iss": os.environ.get("JWT_ISSUER", "vilnacrm-user-service"),
        "aud": os.environ.get("JWT_AUDIENCE", "vilnacrm-api"),
        "sub": str(uuid.uuid4()), "sid": str(uuid.uuid4()), "jti": str(uuid.uuid4()),
        "iat": now, "nbf": now, "exp": now + LIFETIME_SECONDS, "roles": roles,
    }
    parts = [base64url(json.dumps(part).encode()) for part in ({"typ": "JWT", "alg": "RS256"}, claims)]
    signature = openssl("dgst", "-sha256", "-sign", str(private), data=".".join(parts).encode())
    return ".".join([*parts, base64url(signature)])


def main(argv=None):
    parser = argparse.ArgumentParser(description="Print an access token for the local stack.")
    parser.add_argument("roles", nargs="*", default=["ROLE_ADMIN"])
    parser.add_argument("--key-only", action="store_true")
    options = parser.parse_args(argv)
    private = ensure_key(DIRECTORY)
    if not options.key_only:
        print(token(private, options.roles))


if __name__ == "__main__":
    main()
