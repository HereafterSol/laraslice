#!/usr/bin/env python3
"""Deterministic CycloneDX 1.5 SBOM from composer.lock + package-lock.json.

No network, no PHP. Prod composer packages -> scope=required, dev -> excluded
(--include-dev to add as scope=excluded). npm packages from package-lock
v2/v3 `packages` map (root "" skipped); dev flag -> scope=excluded.
Hashes: npm integrity (sha512/sha1) decoded to hex; composer dist.shasum
(sha1) when non-empty. Dependency graph from composer `require` (non-platform)
and npm `dependencies` keys, resolved by name within the same ecosystem.
Deterministic: sorted components/deps, serialNumber is a UUIDv5 of the
component set, timestamp only from SOURCE_DATE_EPOCH (else omitted).
Usage: sbom_generate.py [--root .] [--out sbom.cdx.json] [--check] [--include-dev]
--check regenerates in memory and fails (exit 1) if --out differs (drift gate).
"""
import argparse, base64, hashlib, json, os, sys, uuid
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import quote

NS = uuid.UUID("6ba7b810-9dad-11d1-80b4-00c04fd430c8")  # RFC4122 DNS ns

def purl_composer(name, version):
    return f"pkg:composer/{quote(name, safe='/')}@{quote(version, safe='.-_')}"

def purl_npm(name, version):
    if name.startswith("@"):
        scope, _, rest = name.partition("/")
        return f"pkg:npm/{quote(scope, safe='')}/{quote(rest, safe='')}@{quote(version, safe='.-_')}"
    return f"pkg:npm/{quote(name, safe='')}@{quote(version, safe='.-_')}"

def licenses(raw):
    out = []
    for lic in raw or []:
        if isinstance(lic, str) and lic:
            # SPDX id if simple token, else expression/name
            if all(c.isalnum() or c in "-.+" for c in lic):
                out.append({"license": {"id": lic}})
            else:
                out.append({"expression": lic})
    return out

def build(root: Path, include_dev: bool):
    comps, deps = [], {}
    comp_lock = root / "composer.lock"
    if comp_lock.exists():
        lock = json.loads(comp_lock.read_text())
        groups = [("packages", "required")]
        if include_dev:
            groups.append(("packages-dev", "excluded"))
        by_name = {}
        for key, scope in groups:
            for p in lock.get(key, []):
                ref = purl_composer(p["name"], p["version"])
                by_name[p["name"]] = ref
                c = {"type": "library", "bom-ref": ref, "name": p["name"],
                     "version": p["version"], "purl": ref, "scope": scope}
                if p.get("description"):
                    c["description"] = p["description"]
                lic = licenses(p.get("license"))
                if lic:
                    c["licenses"] = lic
                shasum = (p.get("dist") or {}).get("shasum") or ""
                if shasum:
                    c["hashes"] = [{"alg": "SHA-1", "content": shasum}]
                ref_commit = (p.get("dist") or {}).get("reference") or (p.get("source") or {}).get("reference")
                if ref_commit:
                    c["properties"] = [{"name": "composer:dist-reference", "value": ref_commit}]
                comps.append(c)
        for key, _ in groups:
            for p in lock.get(key, []):
                ref = by_name[p["name"]]
                targets = sorted({by_name[r] for r in (p.get("require") or {})
                                  if r in by_name and r != p["name"]})
                deps[ref] = targets
    npm_lock = root / "package-lock.json"
    if npm_lock.exists():
        lock = json.loads(npm_lock.read_text())
        pkgs = lock.get("packages") or {}
        by_name = {}
        entries = []
        for path, p in pkgs.items():
            if not path or "node_modules/" not in path or not p.get("version"):
                continue
            name = path.rsplit("node_modules/", 1)[1]
            entries.append((name, p))
            by_name.setdefault(name, purl_npm(name, p["version"]))
        seen = set()
        for name, p in entries:
            ref = purl_npm(name, p["version"])
            if ref in seen:
                continue
            seen.add(ref)
            c = {"type": "library", "bom-ref": ref, "name": name,
                 "version": p["version"], "purl": ref,
                 "scope": "excluded" if p.get("dev") else "required"}
            lic = licenses([p["license"]] if p.get("license") else [])
            if lic:
                c["licenses"] = lic
            integ = p.get("integrity") or ""
            if "-" in integ:
                alg, _, b64 = integ.partition("-")
                alg_map = {"sha512": "SHA-512", "sha384": "SHA-384", "sha256": "SHA-256", "sha1": "SHA-1"}
                if alg in alg_map:
                    try:
                        c["hashes"] = [{"alg": alg_map[alg],
                                        "content": base64.b64decode(b64).hex()}]
                    except Exception:
                        pass
            comps.append(c)
            targets = sorted({by_name[d] for d in (p.get("dependencies") or {})
                              if d in by_name and by_name[d] != ref})
            deps.setdefault(ref, targets)
    comps.sort(key=lambda c: c["bom-ref"])
    root_name = root.resolve().name
    try:
        root_name = json.loads((root / "composer.json").read_text()).get("name", root_name)
    except Exception:
        pass
    serial_src = "\n".join(c["bom-ref"] for c in comps)
    metadata = {"tools": [{"vendor": "Certifusion", "name": "tools/sbom_generate.py", "version": "1.0.0"}],
                "component": {"type": "application", "bom-ref": f"pkg:generic/{root_name}",
                              "name": root_name}}
    epoch = os.environ.get("SOURCE_DATE_EPOCH")
    if epoch:
        metadata["timestamp"] = datetime.fromtimestamp(int(epoch), timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    bom = {"bomFormat": "CycloneDX", "specVersion": "1.5",
           "serialNumber": f"urn:uuid:{uuid.uuid5(NS, serial_src)}", "version": 1,
           "metadata": metadata, "components": comps,
           "dependencies": [{"ref": metadata["component"]["bom-ref"],
                             "dependsOn": sorted(c["bom-ref"] for c in comps if c["scope"] == "required")}] +
                           [{"ref": r, "dependsOn": deps[r]} for r in sorted(deps)]}
    return bom

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--root", default=".")
    ap.add_argument("--out", default="sbom.cdx.json")
    ap.add_argument("--check", action="store_true")
    ap.add_argument("--include-dev", action="store_true")
    a = ap.parse_args()
    root = Path(a.root)
    text = json.dumps(build(root, a.include_dev), indent=2, sort_keys=False) + "\n"
    out = root / a.out if not Path(a.out).is_absolute() else Path(a.out)
    if a.check:
        if not out.exists() or out.read_text() != text:
            print(f"SBOM DRIFT: {out} differs from lockfiles — regenerate: "
                  f"python3 tools/sbom_generate.py --root {a.root}", file=sys.stderr)
            return 1
        print(f"SBOM OK: {out} matches lockfiles")
        return 0
    out.write_text(text)
    d = json.loads(text)
    req = sum(1 for c in d["components"] if c["scope"] == "required")
    print(f"SBOM written: {out} components={len(d['components'])} required={req} "
          f"excluded={len(d['components'])-req} deps={len(d['dependencies'])} "
          f"sha256={hashlib.sha256(text.encode()).hexdigest()}")
    return 0

if __name__ == "__main__":
    sys.exit(main())
