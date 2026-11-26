#!/usr/bin/env bash
set -eu
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

address=$(php scripts/serve-address.php)
printf 'Starting PHP development server at http://%s\n' "$address"
exec php -S "$address" -t public scripts/router.php
