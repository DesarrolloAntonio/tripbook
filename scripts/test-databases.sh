#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Tripbook contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Idempotent setup of MariaDB and PostgreSQL test installs: one throwaway
# Nextcloud 35 per database (~/nc35-mysql, ~/nc35-pgsql) with this repository
# linked as apps/tripbook. Needs PHP and composer (scripts/dev-setup.sh).
#
#   bash scripts/test-databases.sh            # set up both
#   NEXTCLOUD_ROOT=~/nc35-mysql composer test:integration
#   NEXTCLOUD_ROOT=~/nc35-pgsql composer test:integration
set -euo pipefail

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
NC_BRANCH="${NEXTCLOUD_BRANCH:-stable35}"
PHP_VERSION="${PHP_VERSION:-8.3}"
DB_NAME=nextcloud_tripbook
DB_USER=tripbook
DB_PASS=tripbook # development only

SUDO=""
if [ "$(id -u)" -ne 0 ]; then SUDO="sudo"; fi

as_postgres() {
	if [ -n "$SUDO" ]; then sudo -u postgres "$@"; else runuser -u postgres -- "$@"; fi
}

install_servers() {
	$SUDO apt-get update
	$SUDO apt-get install -y mariadb-server postgresql "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-pgsql"
	# Containers have no systemd; `service` works in both cases.
	$SUDO service mariadb start
	$SUDO service postgresql start
}

create_mariadb_database() {
	$SUDO mariadb <<SQL
CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'localhost';
SQL
}

create_postgres_database() {
	psql() { as_postgres psql -v ON_ERROR_STOP=1 -tA "$@"; }
	if ! psql -c "SELECT 1 FROM pg_roles WHERE rolname='${DB_USER}'" | grep -q 1; then
		psql -c "CREATE ROLE ${DB_USER} LOGIN PASSWORD '${DB_PASS}'"
	fi
	if ! psql -c "SELECT 1 FROM pg_database WHERE datname='${DB_NAME}'" | grep -q 1; then
		psql -c "CREATE DATABASE ${DB_NAME} OWNER ${DB_USER}"
	fi
}

# $1 = mysql|pgsql
install_nextcloud() {
	local database="$1" dir="$HOME/nc35-$1"
	if [ ! -d "$dir/.git" ]; then
		git clone --branch "$NC_BRANCH" --depth 1 --recurse-submodules --shallow-submodules \
			https://github.com/nextcloud/server.git "$dir"
	fi
	if [ ! -f "$dir/config/config.php" ]; then
		(cd "$dir" && php -d memory_limit=1G occ maintenance:install \
			--database="$database" --database-host=127.0.0.1 --database-name="$DB_NAME" \
			--database-user="$DB_USER" --database-pass="$DB_PASS" \
			--admin-user=admin --admin-pass=admin)
	fi
	local target="$dir/apps/tripbook"
	if [ -L "$target" ] && [ "$(readlink -f "$target")" = "$REPO_DIR" ]; then
		:
	elif [ -e "$target" ] || [ -L "$target" ]; then
		echo "$target exists and is not a link to $REPO_DIR" >&2
		exit 1
	else
		ln -s "$REPO_DIR" "$target"
	fi
	# Never `occ app:remove`: it deletes the repository through the symlink.
	(cd "$dir" && php occ app:enable tripbook)
}

install_servers
create_mariadb_database
create_postgres_database
install_nextcloud mysql
install_nextcloud pgsql
echo "Run: NEXTCLOUD_ROOT=~/nc35-mysql composer test:integration (and ~/nc35-pgsql)"
