#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"
PORT="${PORT:-8080}"
HOST="${HOST:-0.0.0.0}"

echo "Starting NTabhay.cc PHP server at http://localhost:${PORT} (Admin: http://localhost:${PORT}/admin.php)"
exec php -d upload_max_filesize=32M -d post_max_size=36M -S "${HOST}:${PORT}" router.php
