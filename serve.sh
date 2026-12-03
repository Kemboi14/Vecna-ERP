#!/usr/bin/env bash
# Vecna ERP local launcher.
# PHP comes from the flake dev shell (direnv loads it on cd); without it, this
# runs the app through `nix develop`. Usage:  ./serve.sh
set -euo pipefail

cd "$(dirname "$0")"

if ! php -r 'exit(PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION >= 4 && extension_loaded("intl") ? 0 : 1);' 2>/dev/null; then
  if [ -n "${IN_NIX_SHELL:-}" ]; then
    echo "ERROR: the dev shell's PHP is not 8.4+ with intl; check flake.nix" >&2
    exit 1
  fi
  exec nix develop --command "$0" "$@"
fi

HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8000}"

echo "PHP:  $(command -v php)  ($(php -r 'echo PHP_VERSION;'))"
echo "App:  http://${HOST}:${PORT}"
echo "Admin login : http://${HOST}:${PORT}/admin/login   (superadmin@vecna.test / password)"
echo "Owner login : http://${HOST}:${PORT}/app/login      (owner@demo.test / password)"
echo

php artisan serve --host="${HOST}" --port="${PORT}"
