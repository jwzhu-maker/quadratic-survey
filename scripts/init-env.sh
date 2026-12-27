#!/usr/bin/env bash
# Creates a git-ignored .env with random development passwords and a first admin login.
# Safe to re-run: an existing .env is kept as it is.
#   ./scripts/init-env.sh            # then: docker compose up -d --build
set -euo pipefail
cd "$(dirname "$0")/.."

if [ -f .env ]; then
  echo ".env already exists; keeping it."
else
  rand() { head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 20; }
  umask 077
  cat > .env <<ENV
# Local development settings. Git-ignored: never commit this file.
DB_PASSWORD=$(rand)
DB_ROOT_PASSWORD=$(rand)
# First administrator, created when the app starts if no account with this email exists.
ADMIN_EMAIL=${ADMIN_EMAIL:-admin@example.com}
ADMIN_PASSWORD=$(rand)
ENV
  echo "Created .env with random passwords."
fi
echo "See .env for the initial admin login."
