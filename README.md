<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Tripbook

A Nextcloud app (working name) to keep a personal library of travel places:
places, collections, photos and travel times, with a web interface and an
offline-first sync API for mobile clients. Requires Nextcloud 35.

![Tripbook for Nextcloud — Plan every trip, day by day](docs/screenshots/trip.png)

| | |
|---|---|
| ![Every stop, with its photos](docs/screenshots/trip-photos.png) | ![All your trips on one map](docs/screenshots/trips-map.png) |
| ![A wish list of places to visit](docs/screenshots/grid.png) | ![Everything about a place, at a glance](docs/screenshots/sidebar.png) |
| ![Add a place in seconds](docs/screenshots/form.png) | ![Share a trip with a public link](docs/screenshots/trip-public.png) |

![Your next trips on the Dashboard](docs/screenshots/dashboard.png)

A place link pasted in Talk or Text shows as a card:

![The preview card of a place link](docs/screenshots/reference.png)

## What it does

- **Web interface**: a grid of place cards with search, filters (category,
  status, rating, multiple tags with AND matching, collection, maximum drive time) and sorting; a map of the
  places with clusters; a sidebar with the details and photos of a place; a form
  to create and edit places, with a search for the location and a map to pick it
  on; collections and categories in the navigation; and a settings dialog for the home point,
  the photo folder, tags and stop matching. It is available in English and Spanish.

- **Places and collections**: places with name, Markdown description,
  coordinates, category, status, rating, links and tags, grouped in collections.
- **Categories**: five built-in ones (general, place, hotel, tour, route) plus
  your own, each with a name, an icon and a colour that the cards, filters and
  map markers show; deleting one moves its places to General.
- **Photos**: photo rows synced like any entity, image files stored in the
  user's Nextcloud Files (`Tripbook/` by default, hidden from the Photos and
  Memories timelines) with Nextcloud previews and a full-screen lightbox viewer
  with zoom, captions and navigation.
- **Travel times**: drive time and distance from the user's home to each place,
  computed in background jobs with [OSRM](https://project-osrm.org/).
- **Geocoding**: place search by name or address through
  [Nominatim](https://nominatim.org/), cached for 30 days.
- **Autofill**: a draft of a new place from its name (location, Wikipedia
  summary, category, website, freely licensed photos from Wikimedia Commons),
  optionally written up by the instance's AI through Nextcloud's text
  generation. Suggested photos are imported by the server with their credit.
- **Trips from your photos (or planned day by day)**: pick a Photos album, a folder
  of Files, an **Immich album or date range** (zero-copy — without duplicating files into
  Nextcloud Files), or start an itinerary with optional start and end dates to get the page
  of the trip: planned days appear ready for stops and notes, and you can add stops
  from your saved places, by searching a location or by picking a point on the map,
  reorder stops within a day, edit dates and locations, and see the road and walking routes with
  estimated travel time and distance between stops. When your trip has photos (or
  when you add photos later from an album, folder or Immich), they appear day by day with a
  day filter above the map, grouped into stops (named after what is there, and yours
  to rename, merge, split, add and delete), with figures (days, distance, stops,
  photos). Write Markdown notes for the trip, each day and each stop, upload photos directly from your device or pick files from Nextcloud Files into any trip or stop, choose the
  cover photo, hide unwanted photos without touching Files or Immich, and link or create a **Nextcloud Photos** album, **Nextcloud Files** folder or **Immich** album for bidirectional sync when uploading/adding photos or clicking **Sync now** (without duplicating or deleting photos, and respecting photos removed from the linked album). A stop near one of your places asks whether you were
  there — saying yes links the stop and marks the place visited, and a place lists
  the trips it was visited in — or you can save any stop as a new place with its
  photo. Browse all your trips in the Trips overview gallery (`/trips`) with cover
  cards, an all-trips overview map, filters (Planned, With photos, Shared) and search, import or export trips as GPX 1.1
  for OsmAnd, Organic Maps or Garmin, print or save a clean PDF itinerary summary, refresh photo EXIF metadata without losing stops or notes,
  and share any trip via a revocable public
  read-only link, choosing which sections to expose (map, figures, days, notes,
  photos); hidden photos, locations near your home, bookings, checklists, budget and expenses are
  never shared. The photos stay where they are.
- **Budget & expenses per trip**: set an optional trip budget in any currency
  (with a curated dropdown plus custom ISO 4217 codes), log categorized expenses
  (*lodging*, *transport*, *food*, *activity*, *shopping*, *other*) with
  multi-currency totals, budget progress bar, daily average, category breakdown,
  optional link to a booking, and **zero-copy Nextcloud Files receipt
  attachments** (link existing files or upload directly). Kept strictly private
  off public links and synced offline-first with streaming download and
  idempotent upload.
- **Bookings & documents per trip**: keep lodging, flights, trains, car rentals,
  buses, ferries and activities chronologically inside each trip, with
  departure/arrival locations, local times (including International Date Line
  crossings for flights and ferries), confirmation codes with one-click copy,
  booking links, notes and **zero-copy Nextcloud Files attachments** (link PDFs,
  boarding passes and reservations straight from your Files or upload directly without duplicating
  them; deleting a booking or trip never deletes your files). Included in the
  printed itinerary summary and synced offline-first (with streaming attachment
  download and idempotent mobile upload).
- **Checklists / packing lists & reusable templates**: organize each trip's
  packing and preparation tasks by category with quantities and a progress bar,
  start from built-in templates (*Weekend getaway*, *Flight & hotel*, *Outdoor &
  hiking*), or save, edit and reuse your own templates across trips — synced
  offline-first with mobile clients.
- **Sync API** for offline-first clients (pull/push with per-field conflict
  detection, idempotent resends, tombstones) and a **REST API** for scripts
  and other clients. Both are OCS endpoints under
  `/ocs/v2.php/apps/tripbook/api/v1`; see [`docs/sync-protocol.md`](docs/sync-protocol.md)
  and [`openapi.json`](openapi.json).
- **Nextcloud integrations**: your places and trips in the unified search; "Places to
  visit" and "Trips" dashboard widgets with covers, drive times, dates and counts;
  rich link previews for place and trip links, and Smart Picker entries to find and
  insert them.
- **Moving your data**: the Nextcloud *User migration* app exports and imports
  your categories, collections, places, trips, photo links and home point together with your
  files, so you can move to another Nextcloud server (import needs an account
  without Tripbook data; travel times are recalculated afterwards). An import
  links each photo to the file at the path its archive names, so import only
  archives you exported yourself: deleting a photo moves its file to the trash.
- **Databases**: SQLite, MySQL 8.4 and PostgreSQL 16 (all tested in CI; MariaDB is also supported via Nextcloud's MySQL driver).
- Daily cleanup of old tombstones, push results, stale sync clients and
  autofill drafts; autofill requests stuck for 30 minutes are ended every
  5 minutes; all of a user's data is removed when the user is deleted.

## Configuration

Admin settings (app config, e.g. `occ config:app:set tripbook osrm_url --value=...`):

| Key | Default | Meaning |
|---|---|---|
| `osrm_url` | `https://router.project-osrm.org` | Base URL of the OSRM driving routing service. |
| `osrm_foot_url` | `https://routing.openstreetmap.de/routed-foot` | Base URL of the OSRM walking routing service, used automatically for consecutive trip stops within 2 km. |
| `nominatim_url` | `https://nominatim.openstreetmap.org` | Base URL of the Nominatim geocoding service. With the public one, as its usage policy asks, the place search waits for Enter instead of suggesting while typing and the instance sends at most one request a second. |
| `tombstone_days` | `90` | Days a deleted row is kept so that clients learn about the deletion. |
| `map_style_url` | `https://tiles.openfreemap.org/styles/liberty` | MapLibre style of the web map. Browsers fetch it and its tiles directly. |
| `map_extra_domains` | empty | Space-separated hosts the map may also load tiles, sprites and fonts from. The style URL's host is always allowed; invalid entries are ignored. |
| `autofill_enabled` | `true` | Let users fill in a new place from its name. |
| `autofill_ai_enabled` | `true` | Let the autofill draft descriptions with the server's text generation provider, when one is installed. |
| `wikipedia_fallback_lang` | `en` | Wikipedia language used when the user's language has no article. |
| `immich_url` | empty | Base URL of the Immich server used by Nextcloud for server-to-server requests (e.g. `http://192.168.1.50:2283` or `https://photos.example.com`; an optional `/api` suffix is stripped automatically). Local network addresses are allowed. Leave empty to disable Immich integration. |
| `immich_public_url` | empty | Optional browser-facing Immich URL used only for the **Open in Immich** link in the photo lightbox (e.g. `https://photos.example.com`). Leave empty to hide the external link and avoid exposing internal LAN addresses to browsers. |

All of them except `tombstone_days` are also in the **Tripbook** section of the
administration settings (**Administration settings > Tripbook**). The page's content security policy lets the browser
connect to the style host and `map_extra_domains` (and load images and fonts from
them), and load Wikimedia Commons images; nothing else.

### Immich integration (zero-copy & bidirectional album sync)

Tripbook can import trip photos directly from a self-hosted [Immich](https://immich.app/)
instance (v1.106+, v2.x, v3.x and v4.x) **without copying image files into Nextcloud Files**,
and optionally sync trips bidirectionally with Immich albums:

1. **Administrator setup** (**Administration settings > Tripbook**): set **Immich server URL**
   (`immich_url`) to the address reachable from the Nextcloud server (a LAN IP or Docker hostname
   such as `http://192.168.1.50:2283` works out of the box). Optionally set **Immich public URL**
   (`immich_public_url`) if you want an **Open in Immich** button in the photo lightbox pointing to
   the browser-accessible address.
2. **User setup** (**Tripbook > Settings > Immich**): each user creates a personal API key in
   Immich with read-only permissions (`album.read`, `asset.read`, `asset.view`) — or also
   `album.create`, `albumAsset.create` and `asset.upload` if they want to create Immich albums
   and push Tripbook-uploaded photos into Immich with SHA-1 deduplication — and saves it in
   Tripbook. The key is validated before saving, stored encrypted at rest with Nextcloud's instance
   secret (`ICrypto`), and never sent back to the browser. Connected accounts display the detected
   Immich server version and warn if it is older than `1.106`.
3. **Zero-copy imports, previews & bidirectional sync**: importing an **Immich album** or
   **Immich date range** stores only the Immich asset ID, capture timestamp and GPS coordinates
   in Tripbook's database. Thumbnails and lightbox previews are fetched server-side from Immich
   and cached in Nextcloud's `IAppData` (pruned after 30 days by the daily cleanup job), so both
   private trips and public shared links display photos without exposing Immich credentials or
   internal LAN URLs to visitors. When pushing local photos to a linked Immich album, uploads run
   in incremental batches of 20 with SHA-1 deduplication, and photos later removed from the album
   in Immich remain visible in the trip without being re-added.

### HEIC photos

Trips show the previews that Nextcloud makes of the photos, and Nextcloud makes none of HEIC
photos (the format of iPhones) unless its HEIC provider is enabled; the page of a trip says so
when it is not. The provider needs Imagick with HEIC support (`php -r 'print_r(Imagick::queryFormats("HEI*"));'`
lists `HEIC`); if previews still fail with the provider enabled, the Nextcloud log tells why. `enabledPreviewProviders` replaces the default list, so name the usual providers too:

```bash
i=0; for provider in PNG JPEG GIF BMP XBitmap MP3 TXT MarkDown OpenDocument Krita HEIC; do
  occ config:system:set enabledPreviewProviders $i --value="OC\\Preview\\$provider"; i=$((i+1))
done
```

### Background jobs

Travel times and the autofill run in Nextcloud background jobs, so both need
background jobs to run at all, and the autofill feels slow unless they run
promptly. Use system cron (**Administration settings > Basic settings >
Background jobs**) every minute, or keep a worker running for prompt results:

```bash
occ background-job:worker 'OCA\Tripbook\BackgroundJob\RunAutofill'
```

When the AI writes the texts, the autofill job schedules a text generation task
and the draft is finished once the AI provider has run it: how soon depends on
the provider (many run their tasks in background jobs too, which a
`occ taskprocessing:worker` speeds up). If the provider fails, the draft is
finished without the AI's texts. The web form waits two minutes, then offers to
keep waiting.

## Privacy

The server sends data to these external services:

- **OSRM** (travel times, route of a trip) receives the **coordinates of the
  user's home and of each place** with coordinates, whenever a place's
  coordinates or the home change, and the **positions of the stops of a trip**
  (the middle of the photos taken at each) to draw the route between them.
- **Nominatim** (geocoding) receives the **search text** the user types and the
  user's language (`Accept-Language`), also for the autofill, and the
  **position of each stop of a trip**, rounded to about ten metres, to name it
  after what is there. The answers are cached for 30 days. No photo, file name
  or date is sent to either service.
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
- **Immich** (only when `immich_url` is configured by the admin and the user has
  connected a personal API key) receives authenticated requests from the
  Nextcloud server to list albums, query asset metadata/EXIF, download thumbnails,
  and — when the user triggers bidirectional album sync with write permissions —
  create albums and upload Tripbook photos.
  HTTP redirects are disabled so API keys are never forwarded to another host, and
  browsers never talk to `immich_url` directly.

The user's browser contacts two kinds of hosts directly, which the page's
content security policy allows and nothing else: the **map style host**
(`map_style_url` and `map_extra_domains`, by default OpenFreeMap), which sees the
IP address and the area of the map being viewed, and **Wikimedia**
(`upload.wikimedia.org`), from which it loads the thumbnails of the photo
suggestions of the autofill. Photos of places are served by the Nextcloud
server. Point `map_style_url` at a self-hosted style to keep map views private.

Requests carry the User-Agent `Tripbook-Nextcloud-App/<version> (+<repository URL>)` and no user
name or other identifier, but the services see the server's IP address and can
log what they receive. The defaults are the public OpenStreetMap community
instances, which have their own usage policies and are not meant for heavy
use. Both URLs are admin-configurable, and **self-hosting OSRM and Nominatim is
recommended** for privacy (and required for large instances); local network
addresses are allowed for admin-configured services (OSRM, Nominatim and Immich; never for Wikimedia). The server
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

To run the PHP suites on MySQL / MariaDB and PostgreSQL as well (all other checks use
SQLite):

```bash
bash scripts/test-databases.sh                              # idempotent
NEXTCLOUD_ROOT=~/nc35-mysql composer test:integration       # MySQL / MariaDB
NEXTCLOUD_ROOT=~/nc35-pgsql composer test:integration       # PostgreSQL
```

The script installs the servers and PHP drivers with apt, starts them, creates
a database and user per server (`tripbook` / `tripbook`, development only) and installs one throwaway Nextcloud per
database (`~/nc35-mysql`, `~/nc35-pgsql`) with this repository linked as
`apps/tripbook`. Never run `occ app:remove`: it deletes the repository through
the symlink.

To look at the app in a browser instead, copy `.env.example` to `.env`, edit it
and run `docker compose -f compose.dev.yaml up -d`. It listens on this machine only, unless
`NEXTCLOUD_BIND` in `.env` names another address.

To fill an account with demo data (twelve famous European places with a
credited photo from Wikimedia Commons each, or generated placeholders when
Commons cannot be reached, three collections, three demo trips — two documented
with geotagged Wikimedia Commons photos and Markdown notes, one shared publicly,
and one upcoming planned trip — and, on an account without one, a
home in Munich), serve the install, for example with
`php -S localhost:8089 -t ~/nc35`, and run:

```bash
php scripts/seed-demo.php http://localhost:8089     # NC_USER / NC_PASS; on this machine they default to admin / admin
```

The script can be run again: it only adds what is missing. Drive times appear
once the background jobs have run (`occ background-job:worker`).

## Tests and checks

```bash
composer test:unit          # PHPUnit unit tests (tests/Unit)
composer test:integration   # PHPUnit inside the Nextcloud in ~/nc35
composer psalm              # static analysis (level 1)
composer cs:check           # coding standard
composer openapi            # regenerate openapi.json
npm run lint                # ESLint
npm run stylelint           # Stylelint
npm run test                # Vitest unit tests (tests/js)
npm run test:e2e            # Playwright end-to-end and accessibility tests (tests/e2e)
composer test:coverage      # both PHPUnit suites with coverage (needs pcov or Xdebug) into build/coverage
npm run test:coverage       # Vitest with coverage into build/coverage/js
```

The Coverage workflow writes both to the summary of every run. Code that the integration
tests reach only over HTTP runs in a web server and is not counted in the PHP figures.

`tests/bootstrap.php` finds Nextcloud through `NEXTCLOUD_ROOT` (default `~/nc35`).

The end-to-end tests drive Chromium against the install in `~/nc35`, which
Playwright serves with `php -S` on port 8089 (`E2E_PORT`). Build the app first
(`npm run build`) and point `CHROMIUM_PATH` at a system Chromium if Playwright's
own is not installed, for example
`CHROMIUM_PATH=/usr/bin/chromium npm run test:e2e`. They create their own
places and remove them afterwards, and stub the routing service and the web
lookups. The continuous integration runs them too (`.github/workflows/e2e.yml`,
against a Nextcloud server it sets up).

Maintainers: releasing and publishing to the app store is described in
[`docs/RELEASING.md`](docs/RELEASING.md).

### Translations

Source strings are in English (`t()` and `n()` in `src/`, `IL10N` in `lib/`).
`l10n/es.json` is the Spanish translation; edit it, then run `npm run l10n`,
which lists the strings of the source that have no translation and regenerates
`l10n/es.js` (the browser's copy). A unit test fails while a string is untranslated.

### Screenshots

With the demo data in the install and the server running,
`CHROMIUM_PATH=/usr/bin/chromium npm run screenshots` writes the images of this
file to `docs/screenshots/` (1440 x 900, English UI, light theme, plus the trip photo timeline
in the dark theme, including the Trips gallery, overview map, trip view, public shared trip page
and Nextcloud Dashboard widgets). It needs access to the map style host and OSRM, and recalculates
the drive times of the account through a local routing stub (straight-line distance x 1.3 at 80 km/h),
which it configures with `occ`.

## License

AGPL-3.0-or-later. The app icon is the `bag-suitcase` glyph of
[Material Design Icons](https://pictogrammers.com/library/mdi/) by Pictogrammers (Apache-2.0).
