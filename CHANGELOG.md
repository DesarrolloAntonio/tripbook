<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- **Bulk place import** from **Google Maps Takeout** (full `.zip` archives merging `Saved
  Places.json` coordinates with `Saved/*.csv` list notes/tags, or standalone JSON/CSV files),
  **KML / KMZ**, **GPX** waypoints and generic **GeoJSON / CSV** files
  (`POST /api/v1/places/import/preview` and `POST /api/v1/places/import`), with live preview,
  automatic duplicate detection, default status/category, extra tags and optional collection
  assignment. Reads what spreadsheets write (decimal commas, Windows-1252, UTF-16) and Spanish
  headers, places areas at their centre, leaves routes out and names the lists of an archive that
  could not be read
- Export trips, private bookings (flights, trains, lodging, car rentals, activities…) and dated
  stops as an RFC 5545 **iCalendar (`.ics`)** file (`GET /api/v1/trips/{id}/ics`) ready to import
  into Nextcloud Calendar, Apple Calendar or Google Calendar

### Fixed

- Importing a GPX file into a trip keeps the accents of files that are not in UTF-8
- Repeating a GPX import into a trip now warns before saving when stops already match the trip
  (same day, same name and within 25 m), letting you add only the new stops, add all of them,
  or cancel (`POST /api/v1/trips/{id}/gpx/preview` and `skipDuplicates` on
  `POST /api/v1/trips/{id}/gpx`)
- **User migration (`user:export` / `user:import`)**: bumped export schema to v4 (keeping v1–v3
  importable) so checklist templates, checklist items, bookings and expenses are exported and
  imported with their Files attachments linked in the background (preserving any existing
  attachments), and `TripPhotoFileLinker` preserves Immich `externalSource`/`externalId` links
  both when a local file is present and when it is missing
- **Immich album sync**: pre-match local photos without `externalId` (including hidden ones)
  against album SHA-1 checksums (base64 → hex) before importing so photos already in the album
  are linked instead of duplicated — even with >20 photos or a read-only API key
- Importing a GPX file into a trip says why it was refused: too many waypoints, none, or one with
  wrong coordinates

## [0.10.0] - 2026-12-30

### Added

- Bidirectional **Album & folder sync** for trips (**Nextcloud Photos** albums, **Nextcloud
  Files** folders, and **Immich** albums): link an existing album/folder or create a new one
  during or after a trip, sync newly uploaded stop/trip photos on both sides when uploading,
  adding photos, or clicking **Sync now** without duplicating or deleting photos, and show clear
  permission guidance when an Immich API key is read-only
- Per-stop & trip photo uploads and file picker: upload photos directly from your device
  (`PUT /api/v1/trips/{id}/photos/upload?name=...&stopId=...`) or pick individual files from
  Nextcloud Files (`POST /api/v1/trips/{id}/photos` with optional `stopId`) straight into any
  stop or trip, even when the trip already has an album/folder source
- Direct file upload button in web **Bookings** and **Expenses** dialogs alongside *Attach from
  Files*
- Per-trip **Budget & expenses**: optional trip budget (`budgetAmount`, `budgetCurrency`),
  categorized expense tracking (`lodging`, `transport`, `food`, `activity`, `shopping`, `other`),
  multi-currency totals with a currency selector supporting custom ISO codes, budget progress
  bar with daily average and category breakdown, zero-copy **Nextcloud Files** receipt
  attachments with streaming download (`ETag`/`304`) and idempotent raw-body upload, full
  offline-first sync (`expense`), and `expenses: true` capability
- Multi-tag filtering (AND) for places and collections: select multiple tags in the Filters
  popover (which stays open while selecting) with individual removable chips
  (`GET /api/v1/places?tags[]=...`, backward-compatible with `?tag=...`)

### Fixed

- Album sync now tracks per-photo album confirmation (`synced_album_key`): photos removed by
  the user from a linked Nextcloud Photos or Immich album remain visible in the trip and are
  not re-added on subsequent syncs, and photos deleted from a trip do not reappear on
  incremental (`onlyNew`) syncs
- Immich sync reads the album once, uploads local photos in incremental batches of 20
  (`hasMore`), inspects per-asset `addAssetsToAlbum` results, distinguishes missing albums
  (including Immich v4 HTTP 400 not-found responses) from upstream errors, and fails the full
  search if any metadata page fails
- Public trip pages no longer block on OSRM when a route is uncached (loading `/s/{token}/route`
  asynchronously instead), stop querying OSRM after the first service failure while caching
  already-resolved stretches, add `AnonRateLimit` to all public routes, and load only the places
  referenced by the trip's stops for photo previews
- Sync `EntityWriter` now compares JSON objects ignoring key order (preventing false conflicts
  and wasted versions on MySQL 8 and reordered `dayNotes`), `setSource` acquires the version
  lock before reading the trip row, and booking/expense file existence checks run outside DB
  transactions

## [0.9.0] - 2026-12-29

### Added

- Per-trip **Checklist / packing list** grouped by category with quantities, progress bar, built-in
  starter templates (*Weekend getaway*, *Flight & hotel*, *Outdoor & hiking*), user-saved
  reusable templates (create, edit, delete), and full offline-first sync (`checklistItem`,
  `checklistTemplate`)
- Per-trip **Bookings & documents** (lodging, flights, trains, car rentals, buses, ferries,
  activities) with origin/destination locations (`location`, `endLocation`), International Date
  Line support for flights and ferries, confirmation codes, quick copy, booking links, zero-copy
  **Nextcloud Files** attachments with streaming download (`ETag`/`304`), idempotent raw-body
  mobile attachment upload, and full offline-first sync (`booking`)
- Capabilities now advertise `checklists: true` and `bookings: true` alongside `trips: true`

## [0.8.3] - 2026-12-26

### Fixed

- Sync: a new device with more rows than one page (500 by default) no longer starts its first
  download over for ever once old deletions have been purged. Pages of `GET /sync/pull` return
  `purgedVersion`, and clients send it back with the cursor

## [0.8.2] - 2026-12-20

### Added

- Place photos in the **Photos** tab now open in the full-screen lightbox viewer with zoom,
  keyboard/swipe navigation, filmstrip, caption/attribution display, Files link, and cover toggle

### Fixed

- Clicking a photo in the lightbox now zooms in and out on single click (matching the magnifying
  glass cursor) and visibly enlarges images smaller than or close to the viewport size

## [0.8.1] - 2026-12-17

### Changed

- Travel Summary now automatically completes missing road and walking trip distances one trip at a
  time

### Fixed

- Calculated road and walking trip distances are now kept across app updates and server restarts
  instead of reverting to straight-line estimates in the Travel Summary

## [0.8.0] - 2026-12-16

### Added

- Travel Summary view (**Trips > Summary**) with year filtering, travel totals, a map showing the
  points of your trips, a year-by-month travel calendar, and trip cards sortable by distance, days,
  or photos
- Trip cover photo picker on the trip header to choose any visible photo grouped by day or revert
  to the automatic cover
- Color legend and a **Show all** re-framing button on the Places map
- Pause and resume button for the Places banner slideshow
- Explicit home-privacy summary (1 km exclusion radius and hidden item counts, or a warning when no
  home location is set) inside the Share trip dialog

### Changed

- Improved automatic stop names to prefer landmarks, natural features, hamlets, and city
  neighbourhoods over generic city names
- Focused the Places banner ("Your next adventures") on planned places, switching to "Your travel
  library" once all places are visited
- Distinguished elapsed gaps between photos (`later`) from estimated driving or walking times on
  trip legs
- Attributed inter-day transfers to the arrival day (`Transfer · distance`) in both private and
  public trip timelines so daily distances add up to the trip total
- Marked straight-line trip distances with `≈` while road routes are still loading, and updated trip
  figures to reflect the selected day when filtering a trip by day
- Localized map gesture prompts, zoom controls, and attribution controls
- Reduced trip card cover preview sizes for faster gallery loading
- Added `Referrer-Policy: no-referrer` on public shared trip pages

### Fixed

- Stopped treating unreliable photo upload timestamps as capture dates when EXIF dates are missing
  (falling back to unambiguous camera filenames or leaving photos undated)
- Collapsed short back-and-forth stop bounces and discarded impossible GPS speed spikes from routes
  and distances
- Synced light, dark, and high-contrast color schemes with the selected Nextcloud theme, kept map
  attribution text readable in dark mode, improved dark-mode contrast for custom category icons and
  map clusters, and made visited vs. planned map pins distinguishable regardless of category color
- Fixed mobile and narrow-screen layout across the place details panel (single vertical scroll,
  full-screen up to 768 px without the navigation toggle overlapping), Trips grid sticky header
  (preventing the navigation toggle from covering cards while scrolling), Places banner gradient,
  collection headings, filter buttons, and trip headers
- Fixed the banner gradient flickering during photo transitions, kept the Map navigation item
  highlighted when opening a place from the map, padded map framing around the open place sidebar,
  and closed the place form dialog with `Escape`

## [0.7.0] - 2026-12-14

### Added

- Zero-copy Immich integration: admin-configured `immich_url` (supporting LAN/self-hosted
  servers safely) and optional `immich_public_url`, encrypted per-user Immich API keys in Tripbook
  settings with live server version detection (warning on Immich older than `1.106`), instant
  Immich album (supporting Immich v1/v2 and v3) and date-range trip imports without copying files
  into Nextcloud Files, AppData-cached preview proxy (supporting both private views and public
  trip links), "Open in Immich" lightbox link, and EXIF refresh from Immich
- Visible activity indicator and status message while creating trips and importing photos

### Changed

- Added an automated Vitest contract check verifying every REST schema in `openapi.json` against
  its TypeScript type in `src/api/types.ts` (and aligned `TripRoute.legs` to be required)
- Pushed `PlaceRepository` pagination (`LIMIT`/`OFFSET`) and `countWithoutDriveTime` into SQL for
  non-text-filtered queries, and added a migration (`Version1000Date20261215000000`) indexing place
  filters/sorting (`category`, `status`, `updated_at`), daily tombstone purges across all syncable
  tables, and stale sync client cleanup (`last_seen`)
- Extracted shared `useTripViewState` and `useMapLibreMap` composables across `TripView`,
  `PublicTripView`, `MapCanvas`, `TripMap`, `TripsOverviewMap`, and `PhotoLightboxMinimap`

## [0.6.1] - 2026-12-11

### Changed

- Hardened the sync API contract: corrected `SyncMutation` and `SyncMutationResult` OpenAPI schemas
  (optional nullable `baseVersion`, typed field values and entity union responses), documented all
  eight sync entity types in `docs/sync-protocol.md`, enforced per-user rate limits on `/sync/pull`
  (120/min) and `/sync/push` (60/min) plus a 2 MB push body cap (`413`), and replaced
  `applied`/`already_applied` with an explicit `expired`/`result_purged` status for replays older
  than 30 days
- Strengthened public trip share privacy: stops and photos within 1 km of the owner's home are now
  excluded completely from public shares (including stop names, notes, GPX exports, and the public
  photo preview endpoint), and `Show notes` now starts off by default when creating a new public link
- Added per-user rate limits on expensive trip endpoints (`importPhotos`, `refreshPhotos`, `route`,
  `gpx`), `beforeunload` tab-close protection on forms with unsaved changes, hostile Markdown XSS
  tests, and JavaScript test coverage floor thresholds in Vitest
- Replaced the README and Nextcloud App Store showcase with 8 refreshed screenshots

## [0.6.0] - 2026-12-10

### Added

- Automatic walking routes on trip maps for consecutive stops within 2 km, using a configurable
  OSRM walking service (`osrm_foot_url`, defaulting to `https://routing.openstreetmap.de/routed-foot`,
  rate-limited to one request per second on the public server), drawn with a dotted path and
  walking duration estimates on planned legs
- Auto-fill the new trip title from the selected Photos album or folder name (without overwriting
  a name typed manually)
- Added `multimedia` and `dashboard` categories alongside `organization` in `appinfo/info.xml`

### Changed

- Trip routes now follow located photos in chronological order (collapsing consecutive photos
  within 50 m and respecting home-privacy sanitization on public links), while anchoring each
  numbered stop marker on its first located photo and keeping inter-stop legs strictly between stops
- Map photo cluster counters now use a dark badge with a camera icon so only numbered stop markers
  appear as blue circles, and clicking a non-splittable cluster opens all of its photos in the
  lightbox instead of only the first one
- Clicking a stop number in the timeline scrolls to and centers the map on that stop; clicking a
  stop number on the map centers and highlights it with a floating bar to jump to the stop in the
  timeline
- Redesigned full-screen photo lightbox with a translucent top bar (stop name, date/time, photo
  counter, zoom toggle, info toggle), bottom thumbnail filmstrip carousel, swipe & adjacent preload
  navigation, and a slide-over info panel (`I`) featuring an interactive minimap with the trip
  route, "Show on map" button, stop note, and external map links

### Fixed

- Sync trip map photo thumbnails reliably on map idle and keep fallback photo cluster badges
  styled consistently
- Silence missing MapLibre sprite warnings across map views and maximize photo lightbox width on
  mobile screens

## [0.5.0] - 2026-12-08

### Added

- Trips from your photos: pick a Photos album or a folder and Tripbook builds the trip page,
  with a map of where the photos were taken, the photos day by day and a photo viewer.
  The photos stay where they are in Files; deleting a trip never touches them
- Stops: the photos of a trip are grouped into the stops where they were taken, each named after
  what is there (a sight, else the town). Rename a stop, merge it with the one before or after,
  start a new stop at a photo or move a photo to the neighbouring stop from the photo viewer
- The map of a trip draws the route between its stops, along the roads where there are any,
  numbers the stops (clicking a number goes to the stop), and shows photo thumbnails on each spot
  with the number of photos taken around it
- The trip in figures under its name: days, distance, stops and photos
- The days of a trip read as a timeline: the stops hang from a line down the day, and between two
  stops it tells how long and how far the way was
- Long trips stay easy to browse: a day selector above the map filters both the map and the timeline
  by day, grids with more than eight photos fold to one row with a "+N" tile to show the rest, and
  days fold and unfold from their heading
- Pick any photo of a trip as its cover, hide unwanted photos without touching Files (and bring them
  back from "Hidden photos"), and pull newly added files from the same album or folder with "Add new photos"
- Markdown notes on trips, days and stops to write the story of the trip
- Build a trip by hand from your places without needing photos, and add or delete stops on any trip
- Plan trips with start and end dates: planned days appear ready for stops and notes, search or pick a
  location on the map when adding or editing stops, reorder stops within a day, see estimated road
  driving time and distance between planned stops, and add photos later from an album or folder
- Share any trip with a revocable public read-only link, choosing whether to show the map, figures,
  day-by-day timeline, notes and photos; hidden photos and locations near your home are never exposed
- Export any trip (or public shared trip with map enabled) as a GPX 1.1 file with stop waypoints and
  road track segments for OsmAnd, Organic Maps, Garmin and other GPS apps
- Trips overview gallery (`/trips`, "All trips" in the navigation) with 4:3 cover cards, Planned/Shared
  badges, stop and photo counts, quick filters (All, Planned, With photos, Shared), and search
- Refresh photo metadata (`Refresh photo metadata` in trip actions) to re-read EXIF capture dates
  and GPS coordinates from Files for existing trips without touching stops, notes or place links
- Import GPX 1.0/1.1 files (`Import GPX` in trip actions or empty trip state) to create ordered
  stops from `<wpt>` waypoints or `<rtept>` route points
- Find trips directly from Nextcloud's unified search by trip name, notes or stop name
- Rich link preview cards and Smart Picker entries for trip links pasted in Nextcloud Talk, Text, Notes and Deck
- All-trips overview map (`Map` view toggle in `/trips`) showing every trip's stops and routes together
  with solid lines for documented trips, dashed lines for planned trips, hover previews and click-to-open navigation
- Stops meet your places: a stop near one of your places asks whether you were there. Say yes and
  the stop links to the place, which becomes visited; say no and it does not ask again; configurable
  matching distance setting (300 m by default)
- Save a stop as a place: the place form opens with the name and the position of the stop, and the
  new place gets the first photo of the stop
- A place tells the trips it was visited in, each a link to its trip
- Trips dashboard widget ("Trips") showing upcoming and ongoing trips soonest first, followed by
  recent trips, with covers, date ranges, stop/photo counts and direct links
- Printable / Save-as-PDF itinerary view (`Print` action on trips and public shared trip pages)
  with dedicated print layout, automatic unfolding of collapsed days and preserved map rendering
- Trips read the date and the position of HEIC and AVIF photos too, which PHP's exif extension cannot open,
  and the trip page explains when the server has no HEIC preview provider enabled
- API: `/trips`, `/stops` and `/trip-photos`, and the `trip`, `stop` and `tripPhoto` types in sync; capability `trips`
- Export and import of a user's data include their trips and the stops of those

### Changed

- With the public Nominatim server the location search of the place form waits for Enter instead
  of searching while typing, and the whole instance sends it at most one request a second, as its
  usage policy asks. A Nominatim server of your own still searches as you type
- Requests to OpenStreetMap and Wikimedia services tell where to reach the makers of the app (the
  repository), as their usage policies ask

### Fixed

- Photos without an EXIF capture date (such as messaging-app or downloaded images) now stay undated
  instead of inheriting their file upload modification time as a fake capture timestamp
- Public shared trips now preserve stop dates, visit order and map/GPX coordinates even when "Show photos"
  is disabled, keep the shared footer in document flow, expose page title and Open Graph metadata, and
  scroll cleanly on long trips
- Copying a public trip link now works over plain HTTP by selecting the dialog's visible URL field,
  and prompts with the platform keyboard shortcut (`⌘C` / `Ctrl+C`) if the browser refuses programmatic copy
- Printing trips (via the Print button or browser print shortcut) now hides open action menus and
  resizes/refits the map cleanly to paper dimensions without disturbing MapLibre classes
- Overview map hover cards in `/trips` now load their styles reliably, embedded trip maps use cooperative
  scroll gestures with generous marker padding and accessible labels, dashboard thumbnails crop to squares,
  location search deduplicates cached and fresh results, and external trip summaries format localized human-readable dates
- App icons (`img/app.svg` and `img/app-dark.svg`) now start with an XML declaration and explicit dimensions
  so Nextcloud Theming recognises them as SVGs and renders the Tripbook browser tab favicon
- Trip maps now use compact attribution, an isolated stacking context and symmetric bottom fit padding
  (both on screen and when printing) so southernmost stop photo thumbnails are never clipped and map
  controls never paint over the sticky day bar while scrolling
- Private trip headers (title, figures, notes and the sticky day bar) now leave clearance for Nextcloud's
  floating navigation toggle so "All days" and coverless trip titles are never overlapped

- Places that no road leads to from home (overseas, say) no longer stop the calculation of the
  other drive times, are no longer retried every day and no longer get the drive time to the
  nearest road on this side of the sea. They show "No route by road"; the new travel status
  `no_route` tells them apart from `failed`, which now reads "Drive time not available"
- Going to another filter and back before its places arrived showed those places under the first filter
- A place created over the map was missing from the grid (and the other way round) until the filter changed
- The place form asks before closing with unsaved changes; Esc, a click outside or the Back button lost them
- Names sort and are found the same on every database: "avila" comes before "Zaragoza", and a
  search for "avila" finds "Ávila", in places, collections and categories
- After moving the home no drive time measured from the old one is shown while the new ones are
  computed, and a calculation that got lost is taken up again the next day
- Autofill no longer takes a Wikipedia article about another place of the same name far away, nor a
  disambiguation page
- An upload is stored as the kind of image its content is, whatever type the browser declared
- Renaming a tag follows the rules of a tag (trimmed, at most 64 characters) and refreshes link previews
- The API answers 400 instead of a server error to a field named like a number, a photo position
  out of range, a search that grows too long in lower case and, on a MySQL without `utf8mb4`, to
  an emoji it could not store
- An empty or unusable service URL in the admin settings means the default service instead of breaking the map or the search
- Renaming the home without moving it no longer computes every drive time again
- Importing your data never links a photo to the file of another photo
- A finished or failed autofill is not reopened by a late answer of the AI, nor finished by the task of another user
- Tags that differ in an emoji or another sign ("c++", "c#") are no longer offered to be merged in the settings
- A change made in the sidebar just before opening another place is saved to the place it was made on
- "New place" in an empty collection adds the place to that collection
- Scrolling on after editing a place skips or repeats no place in a long list
- Names with `&`, `<` or `>` read as written in dialogs, labels and notices instead of as `&amp;`, `&lt;`, `&gt;`
- An edit left open in the header of a collection or a trip is not saved to the next one shown
- "Show on map" and the Back and Forward buttons move the map when it is already open
- New photos go after the last one also when others were deleted before
- The licence of a suggested photo is no link when Wikimedia Commons gives it no page
- A caption that could not be saved is sent again at the next attempt
- A failed reload after deleting a category or rewriting a tag is told instead of leaving the lists stale without a word
- The banner announces its place to screen readers when you change it, not every six seconds

### Security

- The development Nextcloud of `compose.dev.yaml` listens on this machine only unless `NEXTCLOUD_BIND`
  says otherwise, and the demo seeder tries the development account on this machine only
- The server that signs a release is pinned to a commit, and the tarball is built from the commit, not from the working tree

## [0.4.0] - 2026-12-03

### Added

- Tags in the settings: rename, merge or remove a tag on every place at once, and a hint for
  tags written alike (“pueblo-bonito” and “pueblo bonito”) that merges them in one click
- API: `POST /tags/rename` and `POST /tags/remove`
- Card size: small, medium or large cards in the grid, remembered by the browser; small cards show the category as its icon
- Black for categories
- The menu of a place card marks it as visited or planned, edits it and deletes it, besides
  adding it to collections

### Changed

- Place cards: only the name lies over the photo, on two lines at most; the location moves under it
- Place cards show a badge only for visited places; planned is the usual case and is no longer marked
- A long category name stays on one line over the photo, cut with an ellipsis; hovering shows it whole
- The description field of the place form grows with its text (6 to 16 rows) instead of showing two

## [0.3.3] - 2026-12-02

### Changed

- App store listing: a full description in English and Spanish, documentation links, and
  screenshots pinned to each release's tag

## [0.3.2] - 2026-12-02

### Fixed

- In Chromium browsers (Chrome, Brave, Edge) the banner flickered while the pointer was over its dots

## [0.3.1] - 2026-12-02

### Changed

- New categories are created in the same dialog as they are edited, so the icon and color are
  chosen from the start, and a new category gets a color no other one has yet.
- A category can have any emoji as its icon; cards, the navigation, filters and map markers show it.

## [0.3.0] - 2026-12-02

### Added

- Categories of your own next to the five built-in ones: create them from the navigation, give
  them a name, an icon and a colour, and delete them (their places move to General). Cards,
  the sidebar, filters, the place form, map markers, link previews and search results show
  them.
- Sync and REST API: the `category` entity (`/categories`); a place's `category` is a
  built-in key or the id of one of the user's categories.

### Changed

- The user migration exports custom categories (export format 2; exports of 0.2 still import).

## [0.2.3] - 2026-11-30

### Fixed

- The lists of the filters opened under the filters popover, hiding their first options

## [0.2.2] - 2026-11-30

### Changed

- The banner is a slideshow of up to five covers: it fades to the next one every few seconds,
  holds while the pointer or the focus is on it, has dots to jump to a cover, and does not move
  on its own for users who ask for reduced motion

## [0.2.1] - 2026-11-30

### Added

- A banner over the unfiltered grid with the cover of one of the places and the place and collection counts

## [0.2.0] - 2026-11-29

### Added

- Export and import of a user's Tripbook data with the Nextcloud User migration app
- Release tooling: `scripts/build-release.sh`, app store publishing and end-to-end
  GitHub workflows, and a release guide (`docs/RELEASING.md`)
- Website, repository and screenshot entries in `appinfo/info.xml`

### Fixed

- Element order of `appinfo/info.xml` now follows the app store schema

## [0.1.9] - 2026-11-29

### Added

- First release
- Places in the Nextcloud unified search
- "Places to visit" dashboard widget
- Rich link previews for place links and a Smart Picker entry
- Tested support for SQLite, MySQL/MariaDB and PostgreSQL
