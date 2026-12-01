#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"
PHP_COUNT=0
JS_COUNT=0
while IFS= read -r -d '' file; do php -l "$file" >/dev/null; PHP_COUNT=$((PHP_COUNT+1)); done < <(find . -type f -name '*.php' -not -path './tests/*' -print0)
while IFS= read -r -d '' file; do node --check "$file" >/dev/null; JS_COUNT=$((JS_COUNT+1)); done < <(find . -type f -name '*.js' -print0)
echo "PASS - PHP syntax: $PHP_COUNT files"
echo "PASS - JavaScript syntax: $JS_COUNT files"
php tests/phase1/test_security_helpers.php
python3 tests/phase1/static_checks.py
python3 tests/phase1/schema_check.py
python3 tests/phase1/csrf_check.py
