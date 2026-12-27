#!/usr/bin/env bash
# Setup script for a Claude Code cloud environment (or any fresh Ubuntu box, run as root).
# Installs PHP 8 + MySQL 8, loads the sample database, creates the first admin and serves the app on :8080.
#   bash scripts/cloud-setup.sh
# Then:  LOCAL_MYSQL=1 ./tests/smoke_test.sh
set -euo pipefail
cd "$(dirname "$0")/.."

export DEBIAN_FRONTEND=noninteractive
if ! command -v php >/dev/null || ! command -v mysqld >/dev/null; then
  apt-get update -qq
  apt-get install -y -qq php-cli php-mysql php-mbstring php-xml mysql-server curl >/dev/null
fi

# Random passwords and the admin login live in the git-ignored .env.
./scripts/init-env.sh >/dev/null
set -a; . ./.env; set +a

# Start MySQL (no systemd in containers).
if ! mysqladmin ping --silent 2>/dev/null; then
  mkdir -p /var/run/mysqld && chown mysql:mysql /var/run/mysqld
  (service mysql start >/dev/null 2>&1) || (mysqld_safe >/dev/null 2>&1 &)
  for _ in $(seq 1 30); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done
fi

mysql -uroot <<SQL
CREATE DATABASE IF NOT EXISTS survey_db CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS 'survey'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER 'survey'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT SELECT, INSERT, UPDATE, DELETE ON survey_db.* TO 'survey'@'localhost';
FLUSH PRIVILEGES;
SQL
if [ "$(mysql -uroot -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='survey_db'")" = "0" ]; then
  mysql -uroot survey_db < database/survey_db_dump_20230724.sql
fi
# The app's own account cannot alter tables, so update an older database as root.
DB_HOST=localhost DB_NAME=survey_db MIGRATE_DB_USER=root php scripts/migrate.php

export DB_HOST=127.0.0.1 DB_USER=survey DB_NAME=survey_db APP_BASE_URL=http://localhost:8080
php scripts/create_admin.php

mkdir -p assets/uploads
if ! curl -s -o /dev/null http://localhost:8080/login.php; then
  # The router applies the .htaccess deny rules, which PHP's built-in server ignores.
  # Several workers, so one slow request (such as sending invitations) does not hold up the rest.
  PHP_CLI_SERVER_WORKERS=4 nohup php -S 0.0.0.0:8080 -t . scripts/dev-router.php > /dev/null 2>&1 &
  sleep 1
fi
echo "App running at http://localhost:8080 — see .env for the admin login."
