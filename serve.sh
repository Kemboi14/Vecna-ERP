#!/usr/bin/env bash
# Vecna ERP local launcher.
# Your PHP 8.4 lives in the Nix store (not on PATH), so this script finds it
# and starts the app. Usage:  ./serve.sh
set -euo pipefail

cd "$(dirname "$0")"

# Locate the Nix PHP 8.4 build that has the required extensions.
PHP_BIN_DIR="$(ls -d /nix/store/*php-with-extensions-8.4*/bin 2>/dev/null | head -1 || true)"
if [ -z "${PHP_BIN_DIR}" ]; then
  echo "ERROR: could not find a Nix 'php-with-extensions-8.4*' build." >&2
  echo "Run:  find /nix/store -name php -path '*php-with-extensions-8.4*'" >&2
  exit 1
fi
export PATH="${PHP_BIN_DIR}:${PATH}"

HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8000}"

echo "PHP:  $(command -v php)  ($(php -r 'echo PHP_VERSION;'))"
echo "App:  http://${HOST}:${PORT}"
echo "Admin login : http://${HOST}:${PORT}/admin/login   (superadmin@vecna.test / password)"
echo "Owner login : http://${HOST}:${PORT}/app/login      (owner@demo.test / password)"
echo

php artisan serve --host="${HOST}" --port="${PORT}"
