#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Tripbook contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Builds the app store tarball build/tripbook-<version>.tar.gz (top directory "tripbook/").
# The files to ship are listed here, not excluded: whatever is not named below (tests, sources,
# docs, scripts, dev tooling, node_modules, vendor) stays out. The app has no runtime Composer
# dependencies (Nextcloud autoloads lib/), so vendor/ is not shipped.
#
# Usage: scripts/build-release.sh   (set SKIP_NPM_CI=1 to reuse an installed node_modules)
set -euo pipefail

APP_ID=tripbook
SHIPPED_PATHS=(appinfo lib templates img l10n css js dist LICENSE LICENSES README.md CHANGELOG.md openapi.json)

cd "$(dirname "${BASH_SOURCE[0]}")/.."

version=$(sed -n 's|.*<version>\(.*\)</version>.*|\1|p' appinfo/info.xml)
if [ -z "$version" ]; then
	echo "Could not read the version from appinfo/info.xml" >&2
	exit 1
fi

if [ "${SKIP_NPM_CI:-}" != 1 ]; then
	npm ci
fi
# The build names its files by content hash: remove the previous ones so the tarball holds only current assets.
rm -rf js css dist
npm run build

archive="build/${APP_ID}-${version}.tar.gz"
staging=$(mktemp -d)
trap 'rm -rf "$staging"' EXIT

mkdir -p "$staging/$APP_ID" build
for path in "${SHIPPED_PATHS[@]}"; do
	cp -R "$path" "$staging/$APP_ID/"
done

# Sorted entries and no owner/mtime noise: the same sources give the same archive.
tar --sort=name --owner=0 --group=0 --numeric-owner --mtime='2000-01-01 00:00Z' \
	-C "$staging" -czf "$archive" "$APP_ID"

echo "$archive"
