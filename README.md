<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Tripbook

A Nextcloud app (working name) to keep a personal library of travel places:
places, collections, photos and travel times, with an offline-first sync API
for mobile clients. Requires Nextcloud 35.

## What it does

This repository contains the server side (there is no web interface yet):

- **Places and collections**: places with name, Markdown description,
  coordinates, category, status, rating, links and tags, grouped in collections.
- **Photos**: photo rows synced like any entity, image files stored in the
  user's Nextcloud Files (`Tripbook/` by default, hidden from the Photos and
  Memories timelines) with Nextcloud previews.
- **Travel times**: drive time and distance from the user's home to each place,
  computed in background jobs with [OSRM](https://project-osrm.org/).
- **Geocoding**: place search by name or address through
  [Nominatim](https://nominatim.org/), cached for 30 days.
- **Autofill**: a draft of a new place from its name (location, Wikipedia
  summary, category, website, freely licensed photos from Wikimedia Commons),
  optionally written up by the instance's AI through Nextcloud's text
  generation. Suggested photos are imported by the server with their credit.
- **Sync API** for offline-first clients (pull/push with per-field conflict
  detection, idempotent resends, tombstones) and a **REST API** for scripts
  and a future web UI. Both are OCS endpoints under
  `/ocs/v2.php/apps/tripbook/api/v1`; see [`docs/sync-protocol.md`](docs/sync-protocol.md)
  and [`openapi.json`](openapi.json).
- Daily cleanup of old tombstones, push results, stale sync clients and
  autofill drafts; all
  of a user's data is removed when the user is deleted.

## Configuration

Admin settings (app config, e.g. `occ config:app:set tripbook osrm_url --value=...`):

| Key | Default | Meaning |
|---|---|---|
| `osrm_url` | `https://router.project-osrm.org` | Base URL of the OSRM routing service. |
| `nominatim_url` | `https://nominatim.openstreetmap.org` | Base URL of the Nominatim geocoding service. |
| `tombstone_days` | `90` | Days a deleted row is kept so that clients learn about the deletion. |
| `map_style_url` | `https://tiles.openfreemap.org/styles/liberty` | MapLibre style of the web map. Browsers fetch it and its tiles directly. |
| `map_extra_domains` | empty | Space-separated hosts the map may also load tiles, sprites and fonts from. The style URL's host is always allowed; invalid entries are ignored. |
| `autofill_enabled` | `true` | Let users fill in a new place from its name. |
| `autofill_ai_enabled` | `true` | Let the autofill draft descriptions with the server's text generation provider, when one is installed. |
| `wikipedia_fallback_lang` | `en` | Wikipedia language used when the user's language has no article. |

All of them except `tombstone_days` are also in the **Tripbook** section of the
administration settings. The page's content security policy lets the browser
connect to the style host and `map_extra_domains` (and load images and fonts from
them), and load Wikimedia Commons images; nothing else.

## Before release

- Replace the placeholder donation URL `https://github.com/sponsors/OWNER` in
  `Application::DONATION_URL` and in the `<donation>` element of
  `appinfo/info.xml` (a unit test checks that they match).

## Privacy

The app sends data to these external services, from the server (never from the
user's browser or phone directly):

- **OSRM** (travel times) receives the **coordinates of the user's home and of
  each place** with coordinates, whenever a place's coordinates or the home
  change.
- **Nominatim** (geocoding) receives the **search text** the user types and the
  user's language (`Accept-Language`), also for the autofill.
- **Wikipedia, Wikidata and Wikimedia Commons** (autofill) receive the **search
  text** typed for the autofill and the language, and requests for the
  articles, items and files found for it. Importing a suggested photo downloads
  it from `upload.wikimedia.org`.
- **The admin's AI provider** (autofill, only when `autofill_ai_enabled` is on
  and a text generation provider is installed in Nextcloud) receives the facts
  gathered for the place: the Wikipedia title, summary and page URL, Wikidata
  details (website, coordinates, types, Commons names) and the geocoding result.
  Where that data goes depends on the provider the admin chose (a local model,
  or a hosted service such as OpenAI). No user data beyond the search is sent.

Requests carry the User-Agent `Tripbook-Nextcloud-App/<version>` and no user
name or other identifier, but the services see the server's IP address and can
log what they receive. The defaults are the public OpenStreetMap community
instances, which have their own usage policies and are not meant for heavy
use. Both URLs are admin-configurable, and **self-hosting OSRM and Nominatim is
recommended** for privacy (and required for large instances); local network
addresses are allowed for these two settings (never for Wikimedia). The server
logs failed requests without the URL, so coordinates and search texts do not end
up in the Nextcloud log. Autofill drafts are kept for a day (to answer the same
search again) and then deleted; `autofill_enabled` turns the whole feature off.

## Development setup

```bash
bash scripts/dev-setup.sh
```

The script is idempotent. It installs PHP 8.3 (from packages.sury.org) and
composer, clones Nextcloud `stable35` into `~/nc35`, installs it with SQLite
(`admin` / `admin`, development only), links this repository as
`~/nc35/apps/tripbook`, runs `composer install` and enables the app.

To look at the app in a browser instead, copy `.env.example` to `.env`, edit it
and run `docker compose -f compose.dev.yaml up -d`.

## Tests and checks

```bash
composer test:unit          # PHPUnit unit tests (tests/Unit)
composer test:integration   # PHPUnit inside the Nextcloud in ~/nc35
composer psalm              # static analysis (level 1)
composer cs:check           # coding standard
composer openapi            # regenerate openapi.json
```

`tests/bootstrap.php` finds Nextcloud through `NEXTCLOUD_ROOT` (default `~/nc35`).

## License

AGPL-3.0-or-later.
