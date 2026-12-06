#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Tripbook contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Builds the app store tarball build/tripbook-<version>.tar.gz (top directory "tripbook/").
# The files to ship are listed here, not excluded: whatever is not named below (tests, sources,
# docs, scripts, dev tooling, node_modules, vendor) stays out. The app has no runtime Composer
# dependencies (Nextcloud autoloads lib/), so vendor/ is not shipped.
#
# The tarball is the commit: its sources are read from HEAD, not from the working tree, where a
# file may lie around unversioned; and it is not built at all from a tree that differs from HEAD.
#
# Usage: scripts/build-release.sh   (set SKIP_NPM_CI=1 to reuse an installed node_modules)
set -euo pipefail

APP_ID=tripbook
SOURCE_PATHS=(appinfo lib templates img l10n LICENSE LICENSES README.md CHANGELOG.md openapi.json)
BUILT_PATHS=(css js dist)

cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
	echo "The working tree differs from HEAD: commit or stash the changes, the tarball is built from the commit" >&2
	exit 1
fi

version=$(git show HEAD:appinfo/info.xml | sed -n 's|.*<version>\(.*\)</version>.*|\1|p')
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
git archive HEAD "${SOURCE_PATHS[@]}" | tar -x -C "$staging/$APP_ID"
for path in "${BUILT_PATHS[@]}"; do
	cp -R "$path" "$staging/$APP_ID/"
done

# Sorted entries and no owner/mtime noise: the same sources give the same archive.
tar --sort=name --owner=0 --group=0 --numeric-owner --mtime='2000-01-01 00:00Z' \
	-C "$staging" -czf "$archive" "$APP_ID"

echo "$archive"
