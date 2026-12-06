<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Releasing Tripbook

These are the steps for the maintainer, once, to publish the app in the Nextcloud
app store, and then for every release.

## Before the first release

- [ ] **Donation URL**: set `Application::DONATION_URL` (null hides the Donate
  button) and add the same URL as `<donation>` to `appinfo/info.xml` (a unit
  test checks that they agree).
- [ ] **Name**: confirm the final app name ("Tripbook" is a working name).
- [ ] **Spanish**: have `l10n/es.json` read by a native speaker.
- [ ] **Screenshots**: regenerate them (`npm run screenshots`) if the interface
  changed.

## One-time setup

### 1. The GitHub repository

1. Create an empty repository on GitHub (no README, no licence).
2. Replace the placeholder (below) with the real `owner/repo`, commit it.
3. Push: `git remote add origin git@github.com:<owner>/<repo>.git`, then
   `git push -u origin main`.
4. Enable GitHub Actions. Optionally protect `main` and require the workflows.

### 2. The signing key and certificate

Apps in the store are signed with a certificate issued by the Nextcloud
certificate authority.

1. Generate a key and a certificate signing request (keep the key private and
   backed up; never commit it):

   ```bash
   openssl req -nodes -newkey rsa:4096 -keyout tripbook.key -out tripbook.csr -subj "/CN=tripbook"
   ```

   The common name must be the app id, `tripbook`.
2. Open a pull request at <https://github.com/nextcloud/app-certificate-requests>
   adding `tripbook/tripbook.csr` (follow that repository's README). Say which
   repository the app lives in.
3. When it is merged, the signed certificate (`tripbook.crt`) appears in the same
   repository. Download it.

### 3. Register the app in the store

1. Create an account on <https://apps.nextcloud.com> and log in.
2. Open <https://apps.nextcloud.com/developer/apps/new> and register the app:
   paste the contents of `tripbook.crt` and sign the app id with the key as the
   page instructs:

   ```bash
   echo -n "tripbook" | openssl dgst -sha512 -sign tripbook.key | openssl base64 -A
   ```
3. Copy your API token from <https://apps.nextcloud.com/account/token>.

### 4. GitHub secrets

In the repository, Settings, Secrets and variables, Actions, add:

| Secret | Value |
|---|---|
| `APP_PRIVATE_KEY` | the full content of `tripbook.key` |
| `APP_PUBLIC_CRT` | the full content of `tripbook.crt` |
| `APPSTORE_TOKEN` | the API token from the store account page |

## Every release

1. Move the entries of `[Unreleased]` in `CHANGELOG.md` under a new version and
   date, and set the same version in `appinfo/info.xml`, `package.json` and
   `package-lock.json` (the store reads the changelog from the tarball). The
   `<screenshot>` URLs of `appinfo/info.xml` point to the tag `v<version>` too, and
   the tag must be `v<version>` for them to resolve (a unit test checks the URLs).
2. Run the checks (see the README), commit, and merge to `main`.
3. Try the tarball locally: `scripts/build-release.sh` writes
   `build/tripbook-<version>.tar.gz`. It ships only what Nextcloud needs
   (`appinfo`, `lib`, `templates`, `img`, `l10n`, built `css`, `js` and `dist`,
   licences, README, CHANGELOG, `openapi.json`); the lists are `SOURCE_PATHS` and `BUILT_PATHS` in
   the script, the single source of what ships. The built JavaScript and CSS
   keep their source maps on purpose (they help debugging; the tarball stays
   under 4 MB).
4. Tag and publish a release on GitHub. The tag is the version, optionally with
   a `v` prefix (`v<version>`); the workflow refuses a tag that differs from the
   version in `appinfo/info.xml`:

   ```bash
   git tag v<version> && git push origin v<version>
   gh release create v<version> --title "<version>" --notes-file <(awk -v v="<version>" '/^## \[/ { if (found) exit; found = index($0, "[" v "]") } found' CHANGELOG.md)
   ```
5. Publishing the release runs `.github/workflows/appstore-build-publish.yml`,
   which first requires every workflow that ran on the released commit to have
   passed (it waits up to 30 minutes for those still running, and refuses a commit
   that no workflow ran on). It then builds the tarball, signs it, attaches `tripbook-<version>.tar.gz` and
   its signature to the release and uploads the release to the app store. A
   GitHub **pre-release** is ignored by the workflow (nothing is built or
   published); publish a normal release for that. Check
   the run in the Actions tab and the release on
   `https://apps.nextcloud.com/apps/tripbook`.

## Verifying a release

- App signature (what Nextcloud checks): install the app on a server and run
  `occ integrity:check-app tripbook`; Settings, Administration, Overview must
  not report a code integrity problem.
- Tarball signature (what the store checks): with the certificate's public key,

  ```bash
  openssl x509 -in tripbook.crt -pubkey -noout > tripbook.pub
  openssl base64 -d -A -in tripbook-<version>.signature -out sig.bin
  openssl dgst -sha512 -verify tripbook.pub -signature sig.bin tripbook-<version>.tar.gz
  ```

  It prints `Verified OK`.

## Repository and donation URLs

The repository URL lives in `appinfo/info.xml` (website, bugs, repository and the
screenshot URLs) and `Application::REPOSITORY_URL`; a unit test checks that they agree.

Donation: when there is a donation page, set `Application::DONATION_URL` and add
the same URL as `<donation>` to `appinfo/info.xml` (a unit test checks they
agree).
