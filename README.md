<!--
  - SPDX-FileCopyrightText: 2026 Viajes contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Viajes

A Nextcloud app (working name) to keep a personal library of travel places:
places, collections, photos and travel times, with an offline-first sync API
for mobile clients. Requires Nextcloud 35.

The project is at an early stage: this repository currently contains the app
skeleton and development environment.

## Development setup

```bash
bash scripts/dev-setup.sh
```

The script is idempotent. It installs PHP 8.3 (from packages.sury.org) and
composer, clones Nextcloud `stable35` into `~/nc35`, installs it with SQLite
(`admin` / `admin`, development only), links this repository as
`~/nc35/apps/viajes`, runs `composer install` and enables the app.

To look at the app in a browser instead, copy `.env.example` to `.env`, edit it
and run `docker compose -f compose.dev.yaml up -d`.

## Tests and checks

```bash
composer test:integration   # PHPUnit inside the Nextcloud in ~/nc35
composer psalm              # static analysis (level 1)
composer cs:check           # coding standard
```

`tests/bootstrap.php` finds Nextcloud through `NEXTCLOUD_ROOT` (default `~/nc35`).

## License

AGPL-3.0-or-later.
