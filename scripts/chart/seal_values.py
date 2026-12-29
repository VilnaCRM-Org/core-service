#!/usr/bin/env python3
"""Make and seal every secret value of one environment (docs/platform.md, "Credentials").

Usage: scripts/chart/seal_values.py --env test|prod --cert FILE

FILE is the public certificate of Sealed Secrets in that cluster. The owner runs this on their own computer; it
needs `kubeseal` and `openssl`. It asks for nothing: it makes the application secret and three passwords. A password
that the platform needs too is sealed a second time for it, so both copies come from one run. The printed lines hold
sealed values only, which are no secret. No secret value is shown, stored in a file or put on a command line.

`kubeseal` accepts any certificate, so this first compares the certificate with the SHA-256 that
bootstrap-infrastructure names for the cluster.

Exit status: 0 everything is sealed, 1 a value could not be sealed and nothing is printed, 2 a wrong certificate or a
missing tool.
"""
import argparse
import hashlib
import re
import secrets
import subprocess
import sys
import urllib.request
from pathlib import Path

SETTINGS = "https://raw.githubusercontent.com/VilnaCRM-Org/bootstrap-infrastructure/main/pulumi/clusters/Pulumi.{}.yaml"
# The stack of the cluster, the namespace of the service and the one of Valkey.
CLUSTERS = {
    "test": ("rehearsal", "core-service-test", "valkey-test"),
    "prod": ("main", "core-service", "valkey"),
}


class Refused(Exception):
    """Nothing may be sealed."""


def output_of(*command, given=b""):
    """A secret goes in through the standard input, never as an argument."""
    return subprocess.run(command, input=given, stdout=subprocess.PIPE, check=True).stdout


def named_sum(stack):
    with urllib.request.urlopen(SETTINGS.format(stack), timeout=30) as answer:
        found = re.search(r"sealingCertSha256:\s*([0-9a-f]{64})\s*$", answer.read().decode(), re.MULTILINE)
    if not found:
        raise Refused("bootstrap-infrastructure names no certificate for this cluster")
    return found.group(1)


def check_certificate(path, wanted):
    # With a second block in the file, kubeseal could use another certificate than the one that is checked here.
    if Path(path).read_bytes().count(b"-----BEGIN ") != 1:
        raise Refused(f"{path} must hold one certificate and nothing else")
    try:
        given = hashlib.sha256(output_of("openssl", "x509", "-in", path, "-outform", "DER")).hexdigest()
    except subprocess.CalledProcessError as error:
        raise Refused(f"{path} is no certificate") from error
    if given != wanted:
        raise Refused(f"{path} is not the certificate of this cluster ({given}, wanted {wanted})")


def sealed(cert, namespace, name, value):
    blob = output_of("kubeseal", "--raw", "--scope", "strict", "--cert", cert, "--namespace", namespace,
                     "--name", name, "--from-file=/dev/stdin", given=value.encode()).decode().strip()
    if not blob:
        raise ValueError("kubeseal printed nothing")
    return blob


def lines(env, cert):
    _, namespace, valkey = CLUSTERS[env]
    # Letters and digits only: each password becomes a part of a URL.
    app, runtime, owner, cache = (secrets.token_hex(32) for _ in range(4))
    yield f"# core-service, deploy/chart/values-{env}.yaml"
    for key, value in (("APP_SECRET", app), ("DATABASE_PASSWORD", runtime), ("VALKEY_PASSWORD", cache)):
        yield f"sealedSecret.encryptedData.{key}: {sealed(cert, namespace, 'core-service', value)}"
    yield f"migration.encryptedPassword: {sealed(cert, namespace, 'core-db-migrate', owner)}"
    yield f"# bootstrap-infrastructure, the values of the add-ons databases and valkey for {env}"
    yield f"databases.core.encryptedPassword: {sealed(cert, 'databases', 'core-login', owner)}"
    yield f"databases.core.runtime.encryptedPassword: {sealed(cert, 'databases', 'core-runtime-login', runtime)}"
    # Valkey knows only the hash of the password.
    digest = hashlib.sha256(cache.encode()).hexdigest()
    yield f"sealed.acl.core-service: {sealed(cert, valkey, 'valkey-acl', digest)}"


def main(argv=None, wanted=named_sum):
    parser = argparse.ArgumentParser(description="Make and seal every secret value of one environment.")
    parser.add_argument("--env", choices=tuple(CLUSTERS), required=True)
    parser.add_argument("--cert", required=True)
    args = parser.parse_args(argv)
    try:
        check_certificate(args.cert, wanted(CLUSTERS[args.env][0]))
        output_of("kubeseal", "--version")
    except (Refused, OSError) as error:
        print(f"seal-values: {error}", file=sys.stderr)
        return 2
    try:
        # All or nothing: half a set would leave the two copies of a password apart.
        print("\n".join(list(lines(args.env, args.cert))))
    except (subprocess.CalledProcessError, ValueError, OSError) as error:
        print(f"seal-values: nothing is printed, because a value could not be sealed: {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
