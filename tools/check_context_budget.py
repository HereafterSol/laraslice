#!/usr/bin/env python3
"""Context-budget lint: every AI-load artefact stays inside its budget.

Owner rule: har cheez AI-optimized, context limit me honi chahiye.
Config (JSON): {"root": ".", "entries": [...], "derived": [...]}
Entry: {"label", "path"|"glob", "max_bytes", "target_bytes"?, "max_gzip"?}
  max_bytes    hard cap  -> exceed = FAIL (exit 1)
  target_bytes soft goal -> exceed = WARN (exit 1 only with --strict-targets)
  glob entries apply the caps per matched file and also report the total.
Derived compact artefacts (regenerate with --write-derived, verified always):
  {"type": "json_min", "source", "derived"}   derived == minified source JSON
  {"type": "yaml_bundle", "sources_glob", "derived"}
      derived == all sources concatenated, full-line comments + blank lines
      stripped, data lines verbatim (source stays the authority for rationale)
  {"type": "llms_links", "path"}              every (relative) link exists
Token estimate: bytes/4 (planning figure, +-20%).
Usage: check_context_budget.py [--config PATH] [--root DIR]
       [--write-derived] [--strict-targets] [--json]
Default config: <root>/ai-context/context-budget.json
"""
import argparse, glob, gzip, json, os, re, sys

def bundle_text(root, pattern):
    out = ["# DERIVED compact AI-load bundle - do not hand-edit.",
           "# Source declarations are the authority (rationale comments live there).",
           "# Regenerate: check_context_budget.py --write-derived"]
    for p in sorted(glob.glob(os.path.join(root, pattern))):
        out.append(f"# === {os.path.basename(p)} ===")
        for line in open(p, encoding="utf-8").read().splitlines():
            if line.strip() and not line.lstrip().startswith("#"):
                out.append(line.rstrip())
    return "\n".join(out) + "\n"

def min_json(root, rel):
    obj = json.load(open(os.path.join(root, rel), encoding="utf-8"))
    return json.dumps(obj, separators=(",", ":"), ensure_ascii=False) + "\n"

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--config"); ap.add_argument("--root", default=".")
    ap.add_argument("--write-derived", action="store_true")
    ap.add_argument("--strict-targets", action="store_true")
    ap.add_argument("--json", action="store_true")
    a = ap.parse_args()
    root = os.path.abspath(a.root)
    cfg_path = a.config or os.path.join(root, "ai-context/context-budget.json")
    cfg = json.load(open(cfg_path, encoding="utf-8"))
    if cfg.get("root"):
        root = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(cfg_path)), cfg["root"]))
    rows, fails, warns = [], 0, 0

    for d in cfg.get("derived", []):
        if d["type"] == "json_min":
            want, rel = min_json(root, d["source"]), d["derived"]
        elif d["type"] == "yaml_bundle":
            want, rel = bundle_text(root, d["sources_glob"]), d["derived"]
        elif d["type"] == "llms_links":
            text = open(os.path.join(root, d["path"]), encoding="utf-8").read()
            base = os.path.dirname(os.path.join(root, d["path"]))
            missing = [u for u in re.findall(r"\]\(([^)]+)\)", text)
                       if not u.startswith(("http://", "https://", "#"))
                       and not os.path.exists(os.path.normpath(os.path.join(base, u.split("#")[0])))]
            status = "FAIL" if missing else "ok"
            fails += bool(missing)
            rows.append((d.get("label", d["path"]), len(text.encode()), status,
                         "missing: " + ",".join(missing) if missing else "links ok"))
            continue
        else:
            continue
        path = os.path.join(root, rel)
        if a.write_derived:
            os.makedirs(os.path.dirname(path), exist_ok=True)
            open(path, "w", encoding="utf-8", newline="").write(want)
        got = open(path, encoding="utf-8").read() if os.path.exists(path) else None
        ok = got == want
        fails += not ok
        rows.append((d.get("label", rel), len(want.encode()),
                     "ok" if ok else "FAIL",
                     "derived fresh" if ok else "STALE derived - run --write-derived"))

    for e in cfg.get("entries", []):
        paths = sorted(glob.glob(os.path.join(root, e["glob"]))) if "glob" in e \
            else [os.path.join(root, e["path"])]
        if not paths:
            fails += 1; rows.append((e["label"], 0, "FAIL", "no file matched")); continue
        total = 0
        for p in paths:
            data = open(p, "rb").read(); total += len(data)
            rel = os.path.relpath(p, root)
            if len(data) > e["max_bytes"]:
                fails += 1; rows.append((rel, len(data), "FAIL", f"> max {e['max_bytes']}"))
            elif e.get("max_gzip") and len(gzip.compress(data)) > e["max_gzip"]:
                fails += 1; rows.append((rel, len(data), "FAIL",
                                         f"gzip {len(gzip.compress(data))} > {e['max_gzip']}"))
            elif e.get("target_bytes") and len(data) > e["target_bytes"]:
                warns += 1; rows.append((rel, len(data), "WARN", f"> target {e['target_bytes']}"))
            elif "glob" not in e:
                rows.append((rel, len(data), "ok", ""))
        if "glob" in e:
            rows.append((e["label"] + f" ({len(paths)} files)", total, "info", "total"))

    if a.json:
        print(json.dumps({"rows": rows, "fails": fails, "warns": warns}, indent=1))
    else:
        for label, size, status, note in rows:
            print(f"{status:4s} {size:8d}B ~{size//4:6d}tok  {label}  {note}")
        print(f"CONTEXT BUDGET: {'FAIL' if fails else 'PASS'} "
              f"({fails} fail, {warns} warn{', strict' if a.strict_targets else ''})")
    return 1 if fails or (a.strict_targets and warns) else 0

if __name__ == "__main__":
    sys.exit(main())
