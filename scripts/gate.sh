#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

cmd="${1:-verify-all}"

verify_vendor_manifest() {
  if [ -f lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256 ]; then
    if command -v sha256sum >/dev/null 2>&1; then
      (cd lib/wenpai-admin-ui && grep -v '^#' VENDOR_MANIFEST.sha256 | sha256sum -c - >/dev/null)
    else
      (cd lib/wenpai-admin-ui && grep -v '^#' VENDOR_MANIFEST.sha256 | shasum -a 256 -c - >/dev/null)
    fi
  fi
}

run_lint() {
  find . \( -path ./vendor -o -path ./node_modules -o -path ./.git -o -path ./dist -o -path ./build \) -prune -o -name '*.php' -print0 | xargs -0 -n1 -P 8 php -l >/dev/null
  verify_vendor_manifest
  if [ -f scripts/public-docs-gate.py ]; then
    python3 scripts/public-docs-gate.py >/dev/null
  fi
  if [ -x vendor/bin/phpcs ]; then
    composer phpcs
  fi
  if [ -x vendor/bin/phpstan ]; then
    composer phpstan
  fi
  echo "LINT PASS (wpslug)"
}

run_test() {
  php tests/php/run.php
  php tests/php/test-m112-modularity.php
  php tests/php/test-suite-integration.php
  php tests/test-m166-modularity.php
  php tests/unit-ecosystem-interop.php
  php tests/unit-wpslug-abilities.php
  php tests/unit-uninstall.php
  php tests/unit-plugincore-wave4.php
  php tests/unit-golden-template-v0162.php
  php tests/unit-wave7-s2-unlock-gates.php
  php tests/unit-release-audit-20270102.php
  echo "TEST PASS (wpslug)"
}

run_package() {
  python3 scripts/build-candidate.py --check
  local tmp_dir
  tmp_dir="$(mktemp -d)"
  trap 'rm -rf "$tmp_dir"' RETURN
  python3 scripts/build-candidate.py -o "$tmp_dir/wpslug-candidate.zip" >/dev/null
  unzip -tq "$tmp_dir/wpslug-candidate.zip" >/dev/null
  echo "PACKAGE PASS (wpslug)"
}

case "$cmd" in
  lint) run_lint ;;
  test) run_test ;;
  package) run_package ;;
  verify-all) run_lint && run_test && run_package ;;
  *) echo "Usage: $0 {lint|test|package|verify-all}" >&2; exit 2 ;;
esac
