#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Tripbook contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Idempotent development environment setup: PHP 8.3, composer and a throwaway
# Nextcloud 35 (SQLite) in ~/nc35 with this repository linked as apps/tripbook.
set -euo pipefail

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
NC_DIR="${NEXTCLOUD_ROOT:-$HOME/nc35}"
NC_BRANCH="${NEXTCLOUD_BRANCH:-stable35}"
PHP_VERSION="${PHP_VERSION:-8.3}"
EXTENSIONS=(cli common ctype curl dom gd intl mbstring xml zip sqlite3 bcmath gmp opcache apcu)

SUDO=""
if [ "$(id -u)" -ne 0 ]; then SUDO="sudo"; fi

install_php() {
	if command -v php >/dev/null 2>&1 && php -r 'exit(PHP_VERSION_ID >= 80300 && PHP_VERSION_ID < 80600 ? 0 : 1);'; then
		echo "PHP $(php -r 'echo PHP_VERSION;') already installed"
		return
	fi
	$SUDO apt-get update
	$SUDO apt-get install -y ca-certificates curl lsb-release gnupg unzip git
	if [ ! -f /etc/apt/sources.list.d/php-sury.list ]; then
		curl -fsSL https://packages.sury.org/php/apt.gpg | $SUDO tee /usr/share/keyrings/php-sury.gpg >/dev/null
		echo "deb [signed-by=/usr/share/keyrings/php-sury.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" \
			| $SUDO tee /etc/apt/sources.list.d/php-sury.list >/dev/null
		$SUDO apt-get update
	fi
	local pkgs=()
	for ext in "${EXTENSIONS[@]}"; do pkgs+=("php${PHP_VERSION}-${ext}"); done
	$SUDO apt-get install -y "${pkgs[@]}"
	$SUDO update-alternatives --set php "/usr/bin/php${PHP_VERSION}" || true
}

install_composer() {
	if command -v composer >/dev/null 2>&1; then
		echo "composer already installed"
		return
	fi
	# As https://getcomposer.org/download/ asks: the installer is run only when it is the one
	# its makers published, and never as root; only the finished program is copied with sudo.
	local tmp expected actual
	tmp="$(mktemp -d)"
	curl -fsSL https://getcomposer.org/installer -o "$tmp/installer.php"
	expected="$(curl -fsSL https://composer.github.io/installer.sig)"
	actual="$(php -r 'echo hash_file("sha384", $argv[1]);' "$tmp/installer.php")"
	if [ "$expected" != "$actual" ]; then
		rm -rf "$tmp"
		echo "The Composer installer does not match its published checksum" >&2
		exit 1
	fi
	php "$tmp/installer.php" --quiet --install-dir="$tmp" --filename=composer
	$SUDO install -m 0755 "$tmp/composer" /usr/local/bin/composer
	rm -rf "$tmp"
}

# The app is linked into the instance and enabled there, and the tests write to its database:
# an instance that exists already must be the throwaway kind this script makes.
require_throwaway_instance() {
	if [ ! -f "$NC_DIR/config/config.php" ]; then
		return
	fi
	local database
	database="$(cd "$NC_DIR" && php occ config:system:get dbtype 2>/dev/null || true)"
	if [ "$database" != "sqlite3" ]; then
		echo "$NC_DIR is a Nextcloud on '${database:-an unknown database}', not the SQLite development install of this script." >&2
		echo "Point NEXTCLOUD_ROOT at an empty directory or at such an install." >&2
		exit 1
	fi
}

install_nextcloud() {
	if [ ! -d "$NC_DIR/.git" ]; then
		git clone --branch "$NC_BRANCH" --depth 1 --recurse-submodules --shallow-submodules \
			https://github.com/nextcloud/server.git "$NC_DIR"
	fi
	if [ ! -f "$NC_DIR/config/config.php" ]; then
		(cd "$NC_DIR" && php -d memory_limit=1G occ maintenance:install \
			--database=sqlite --admin-user=admin --admin-pass=admin)
	fi
}

link_app() {
	local target="$NC_DIR/apps/tripbook"
	if [ -L "$target" ] && [ "$(readlink -f "$target")" = "$REPO_DIR" ]; then
		return
	fi
	if [ -e "$target" ] || [ -L "$target" ]; then
		echo "$target exists and is not a link to $REPO_DIR" >&2
		exit 1
	fi
	ln -s "$REPO_DIR" "$target"
}

install_php
install_composer
require_throwaway_instance
install_nextcloud
link_app
(cd "$REPO_DIR" && composer install --no-interaction)
(cd "$NC_DIR" && php occ app:enable tripbook)
php "$NC_DIR/occ" status
