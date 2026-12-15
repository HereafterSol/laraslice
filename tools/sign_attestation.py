#!/usr/bin/env python3
"""Ed25519 signing + Sigstore-style attestation, local/offline.

Produces an in-toto Statement v1 wrapped in a DSSE envelope (the same shape
Sigstore/cosign attestations use), signed with a local Ed25519 key.
This is NOT Sigstore keyless: no Fulcio cert, no Rekor transparency log.
Production path is CI OIDC keyless (see .github/workflows/ci.yml sbom job,
actions/attest-sbom); this tool is the offline/dev equivalent and verifier.

Key handling: private key is a raw 32-byte seed, base64, in a file with
0600 perms OUTSIDE the repo (default ~/.local/share/certifusion-signing/).
It is never printed. Public key + fingerprint are safe to commit.

Commands:
  keygen [--key PATH] [--pub PATH]     create keypair (refuses overwrite)
  sign   --key PATH --subject FILE [--subject FILE...] [--out attestation.dsse.json]
         [--predicate-type URI] [--builder-id ID]
  verify --pub PATH --envelope FILE [--subject FILE...]
         checks signature AND that each --subject file's sha256 is in the statement
  self-test                            ephemeral key, sign+verify+tamper-reject
Requires: python3-cryptography (present on VM; CI installs it).
"""
import argparse, base64, hashlib, json, os, sys
from pathlib import Path

try:
    from cryptography.hazmat.primitives.asymmetric.ed25519 import (
        Ed25519PrivateKey, Ed25519PublicKey)
    from cryptography.exceptions import InvalidSignature
except ImportError:
    print("missing dependency: pip install cryptography", file=sys.stderr); raise SystemExit(2)

DEFAULT_KEY = Path.home() / ".local/share/certifusion-signing/dev-ed25519.key"
PAYLOAD_TYPE = "application/vnd.in-toto+json"

def pae(payload_type: str, payload: bytes) -> bytes:
    t = payload_type.encode()
    return b"DSSEv1 " + str(len(t)).encode() + b" " + t + b" " + \
           str(len(payload)).encode() + b" " + payload

def fingerprint(pub_raw: bytes) -> str:
    return hashlib.sha256(pub_raw).hexdigest()

def load_key(path: Path) -> Ed25519PrivateKey:
    return Ed25519PrivateKey.from_private_bytes(base64.b64decode(path.read_text().strip()))

def load_pub(path: Path) -> Ed25519PublicKey:
    return Ed25519PublicKey.from_public_bytes(base64.b64decode(path.read_text().strip()))

def statement(subjects, predicate_type, builder_id):
    return {
        "_type": "https://in-toto.io/Statement/v1",
        "subject": [{"name": Path(s).name,
                     "digest": {"sha256": hashlib.sha256(Path(s).read_bytes()).hexdigest()}}
                    for s in subjects],
        "predicateType": predicate_type,
        "predicate": {
            "builder": {"id": builder_id},
            "buildType": "https://certifusion.local/attestation/sbom-sign/v1",
            "invocation": {"configSource": {"entryPoint": "tools/sign_attestation.py sign"}},
            "metadata": {"completeness": {"parameters": False, "environment": False,
                                          "materials": True},
                         "reproducible": True},
            "materials": [{"uri": f"file://{Path(s).name}",
                           "digest": {"sha256": hashlib.sha256(Path(s).read_bytes()).hexdigest()}}
                          for s in subjects],
        },
    }

def sign_envelope(key, subjects, predicate_type, builder_id):
    payload = json.dumps(statement(subjects, predicate_type, builder_id),
                         sort_keys=True, separators=(",", ":")).encode()
    sig = key.sign(pae(PAYLOAD_TYPE, payload))
    pub_raw = key.public_key().public_bytes_raw()
    return {"payloadType": PAYLOAD_TYPE,
            "payload": base64.b64encode(payload).decode(),
            "signatures": [{"keyid": fingerprint(pub_raw),
                            "sig": base64.b64encode(sig).decode()}]}

def verify_envelope(pub, envelope, subjects):
    payload = base64.b64decode(envelope["payload"])
    if envelope.get("payloadType") != PAYLOAD_TYPE:
        return False, "unexpected payloadType"
    ok = False
    for s in envelope.get("signatures", []):
        try:
            pub.verify(base64.b64decode(s["sig"]), pae(PAYLOAD_TYPE, payload)); ok = True
        except InvalidSignature:
            pass
    if not ok:
        return False, "signature invalid"
    stmt = json.loads(payload)
    digests = {x["digest"]["sha256"] for x in stmt.get("subject", [])}
    for s in subjects:
        if hashlib.sha256(Path(s).read_bytes()).hexdigest() not in digests:
            return False, f"subject digest mismatch: {s}"
    return True, f"subjects={len(stmt.get('subject', []))} predicateType={stmt.get('predicateType')}"

def main():
    ap = argparse.ArgumentParser(); sub = ap.add_subparsers(dest="cmd", required=True)
    k = sub.add_parser("keygen"); k.add_argument("--key", default=str(DEFAULT_KEY))
    k.add_argument("--pub", default="tools/signing/dev-ed25519.pub")
    s = sub.add_parser("sign"); s.add_argument("--key", default=str(DEFAULT_KEY))
    s.add_argument("--subject", action="append", required=True)
    s.add_argument("--out", default="attestation.dsse.json")
    s.add_argument("--predicate-type", default="https://slsa.dev/provenance/v1")
    s.add_argument("--builder-id", default="certifusion-local-dev-ed25519")
    v = sub.add_parser("verify"); v.add_argument("--pub", required=True)
    v.add_argument("--envelope", required=True); v.add_argument("--subject", action="append", default=[])
    sub.add_parser("self-test")
    a = ap.parse_args()

    if a.cmd == "keygen":
        key_path, pub_path = Path(a.key).expanduser(), Path(a.pub)
        if key_path.exists():
            print(f"REFUSING overwrite existing key: {key_path}", file=sys.stderr); return 1
        key = Ed25519PrivateKey.generate()
        key_path.parent.mkdir(parents=True, exist_ok=True)
        fd = os.open(key_path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(fd, "w") as f:
            f.write(base64.b64encode(key.private_bytes_raw()).decode() + "\n")
        pub_raw = key.public_key().public_bytes_raw()
        pub_path.parent.mkdir(parents=True, exist_ok=True)
        pub_path.write_text(base64.b64encode(pub_raw).decode() + "\n")
        print(f"keygen OK private={key_path} (0600, outside repo) pub={pub_path} "
              f"fingerprint=sha256:{fingerprint(pub_raw)}")
        return 0
    if a.cmd == "sign":
        env = sign_envelope(load_key(Path(a.key).expanduser()), a.subject,
                            a.predicate_type, a.builder_id)
        Path(a.out).write_text(json.dumps(env, indent=2) + "\n")
        print(f"signed subjects={len(a.subject)} out={a.out} keyid=sha256:{env['signatures'][0]['keyid']}")
        return 0
    if a.cmd == "verify":
        ok, msg = verify_envelope(load_pub(Path(a.pub)),
                                  json.loads(Path(a.envelope).read_text()), a.subject)
        print(("VERIFY OK " if ok else "VERIFY FAIL ") + msg)
        return 0 if ok else 1
    if a.cmd == "self-test":
        import tempfile
        key = Ed25519PrivateKey.generate()
        with tempfile.TemporaryDirectory() as td:
            f = Path(td) / "sbom.cdx.json"; f.write_text('{"bomFormat":"CycloneDX"}')
            env = sign_envelope(key, [str(f)], "https://slsa.dev/provenance/v1", "self-test")
            ok1, _ = verify_envelope(key.public_key(), env, [str(f)])
            f.write_text('{"bomFormat":"TAMPERED"}')
            ok2, _ = verify_envelope(key.public_key(), env, [str(f)])
            env2 = json.loads(json.dumps(env)); env2["payload"] = base64.b64encode(b"{}").decode()
            ok3, _ = verify_envelope(key.public_key(), env2, [])
        print(f"self-test sign+verify={'PASS' if ok1 else 'FAIL'} "
              f"tampered-subject-rejected={'PASS' if not ok2 else 'FAIL'} "
              f"tampered-payload-rejected={'PASS' if not ok3 else 'FAIL'}")
        return 0 if (ok1 and not ok2 and not ok3) else 1

if __name__ == "__main__":
    sys.exit(main())
