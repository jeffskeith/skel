#!/usr/bin/env bash
set -e
if [ ! -f .env ]; then
  echo ".env file not found. Copy .env.example to .env and update it first."
  exit 1
fi
set -a
. ./.env
set +a
HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8080}"
echo "Starting PHP dev server on ${HOST}:${PORT}"
php -S "${HOST}:${PORT}" -t public
