#!/usr/bin/env bash
# CI first-run prep: run every CI job's steps locally, no push needed.
#   tools/ci_local_dryrun.sh [--full]   (--full also runs the php test suite)
# Mirrors .github/workflows/ci.yml jobs: tests / conformance / budget / sbom-sign.
# What local CANNOT prove (first real Actions run still needed): GitHub-hosted
# runner image, OIDC/Sigstore attestation, LARASLICE_REPO_TOKEN secret,
# actions/* major-tag resolution. Those stay on the owner-push checklist.
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; cd "$ROOT"
FULL=0; [ "${1:-}" = "--full" ] && FULL=1
FAIL=0; SKIP=0
step() { echo "== $1"; }
ok()   { echo "PASS $1"; }
bad()  { echo "FAIL $1"; FAIL=$((FAIL+1)); }
skip() { echo "SKIP $1 ($2)"; SKIP=$((SKIP+1)); }

step "workflow YAML + job census"
PYBIN=python3; python3 -c "import yaml" 2>/dev/null || PYBIN=/usr/bin/python3
$PYBIN - <<'PY' && ok "ci.yml parses, 5 jobs" || bad "ci.yml"
import yaml
d = yaml.safe_load(open(".github/workflows/ci.yml"))
jobs = sorted(d["jobs"])
assert jobs == ["budget", "cli-evidence", "conformance", "sbom-sign", "tests"], jobs
for name, job in d["jobs"].items():
    assert job.get("runs-on") and job.get("steps"), name
print("jobs:", ", ".join(jobs))
# First-run risk census: unpinned actions + secrets referenced
import re
text = open(".github/workflows/ci.yml").read()
print("actions:", sorted(set(re.findall(r"uses:\s*(\S+)", text))))
print("secrets referenced:", sorted(set(re.findall(r"secrets\.(\w+)", text))) or "none")
PY

step "composer validate"
if command -v composer >/dev/null; then COMPOSER=composer
elif [ -f "$HOME/workspace/bin/composer" ]; then COMPOSER="php $HOME/workspace/bin/composer"
else COMPOSER=""; fi
if [ -n "$COMPOSER" ]; then
  COMPOSER_ALLOW_SUPERUSER=1 $COMPOSER validate --strict >/dev/null 2>&1 && ok "composer validate --strict" || bad "composer validate"
else skip "composer validate" "composer not on PATH"; fi

step "budget job"
python3 tools/check_context_budget.py --config tools/context-budget.json >/dev/null 2>&1 \
  && ok "context budget" || bad "context budget"

step "sbom-sign job"
python3 tools/sbom_generate.py --root . --check >/dev/null 2>&1 \
  && ok "sbom drift gate" || bad "sbom drift (regenerate + re-sign)"
if python3 -c "import cryptography" 2>/dev/null; then
  python3 tools/sign_attestation.py self-test >/dev/null 2>&1 && ok "signing self-test" || bad "signing self-test"
  SUBJ="--subject sbom.cdx.json --subject composer.lock"
  [ -f package-lock.json ] && SUBJ="$SUBJ --subject package-lock.json"
  python3 tools/sign_attestation.py verify --pub tools/signing/dev-ed25519.pub \
    --envelope attestation.dsse.json $SUBJ >/dev/null 2>&1 \
    && ok "committed attestation verify" || bad "attestation verify (re-sign after lockfile change)"
else
  skip "signing self-test + attestation verify" "python3-cryptography absent locally; CI pip-installs it"
fi

step "conformance job"
if [ -f tools/conformance/fixtures.json ]; then
  php tools/conformance-runner.php tools/conformance/fixtures.json >/dev/null 2>&1 \
    && ok "conformance fixtures" || bad "conformance fixtures"
elif [ "$FULL" = 1 ]; then
  vendor/bin/phpunit --filter Conformance >/dev/null 2>&1 && ok "conformance phpunit" || bad "conformance phpunit"
else skip "conformance phpunit" "use --full"; fi

step "tests job"
if [ "$FULL" = 1 ]; then
  if [ -f artisan ]; then php artisan test >/dev/null 2>&1 && ok "php artisan test" || bad "php artisan test"
  else vendor/bin/phpunit >/dev/null 2>&1 && ok "phpunit" || bad "phpunit"; fi
else skip "test suite" "use --full (CI runs it on PHP 8.5)"; fi

step "shell scripts syntax"
SFAIL=0; for f in tools/backup/*.sh tools/*.sh; do [ -f "$f" ] && { bash -n "$f" || SFAIL=1; }; done
[ "$SFAIL" = 0 ] && ok "bash -n tools/*.sh" || bad "bash syntax"

echo "CI_DRYRUN fail=$FAIL skip=$SKIP full=$FULL"
[ "$FAIL" = 0 ]
