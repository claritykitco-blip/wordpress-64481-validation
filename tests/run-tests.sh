#!/bin/sh
set -eu
cd "$(dirname "$0")"
python3 test_reference.py
if ! command -v php >/dev/null 2>&1; then
  echo "BLOCKED: PHP CLI is not installed; PHP tests have NOT run." >&2
  exit 2
fi
php -l ../prototype/defensive-policy.php
php -l test_policy.php
php test_policy.php
