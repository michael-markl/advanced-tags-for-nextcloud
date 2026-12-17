<!--
  - SPDX-FileCopyrightText: 2026 Personal tags contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Development

## Repository

| Path | Content |
| --- | --- |
| `server_apps/personal_tags/` | The `personal_tags` app (PHP, TypeScript and Vue) |
| `server_apps/systemtags_sync/` | The `systemtags_sync` app (PHP) |
| `tagscloud-desktop/` | Tagscloud, as a git submodule |
| `e2e/` | End-to-end test of Tagscloud against a server with both apps |
| `doc/` | Documentation |

Clone with `git clone --recurse-submodules`, or run `git submodule update --init` in an existing
clone. The submodule follows Tagscloud's `stable` branch and is pinned to a release tag. To move it
to a newer release, for example `v35.0.5-tagscloud.3`:

```sh
git -C tagscloud-desktop fetch --tags origin
git -C tagscloud-desktop checkout v35.0.5-tagscloud.3
git add tagscloud-desktop
```

Tagscloud itself is developed, built and tested in
[its own repository](https://github.com/michael-markl/tagscloud-desktop).

## Building and testing the apps

Each app's README has its build and test commands:
[personal_tags](../server_apps/personal_tags/README.md),
[systemtags_sync](../server_apps/systemtags_sync/README.md). The PHP tests run against a Nextcloud
server checkout with the app enabled.

What the suites cover:

- **`personal_tags`:** PHPUnit for storage, change feed, access checks and controllers, including
  inaccessible files and purged revisions; Vitest for the Files app integration.
- **`systemtags_sync`:** PHPUnit for propagation in home folders, shares and group folders, mount
  combination for share recipients, visible versus hidden tags, tag rename, deletion and visibility
  change, repair, the capability and the WebDAV properties.

## End-to-end test

[`e2e/run.sh`](../e2e/run.sh) gets `tagscloudcmd`, the command-line client of Tagscloud, for the
commit of `tagscloud-desktop`, starts Nextcloud 33 with both apps in a container, and runs
[`e2e/test_desktop_client.py`](../e2e/test_desktop_client.py):

- personal tags changed locally and on the server, merged, kept across downloads, and picked up by
  a second client;
- system tags as `shared/` tags: server changes without content change, local additions, removals
  and new tags, and a server-side rename;
- hidden tags for an admin, and none for a non-admin.

It needs Docker (or `CONTAINER=podman`), curl and python3 on Linux.

`tagscloudcmd` comes from the Tagscloud release whose tag points at the submodule's commit: the
script downloads its AppImage into `e2e/.tagscloud/`, checks it against the release's
`SHA256SUMS.txt` and runs `tagscloudcmd` from the extracted AppImage. Without such a release, or if
its AppImage has no `tagscloudcmd`, the script builds it from the submodule in a container, as
`TAGSCLOUD_FROM=source` always does. `TAGSCLOUD_FROM=release` fails instead of building.

## Continuous integration

`.github/workflows/ci.yml` runs on pushes to `main`, tags `v*`, pull requests and on demand:

| Job | What it does |
| --- | --- |
| App frontend and package | Vitest, type check and build of `personal_tags`, then packs the app; uploaded as an artifact |
| System tags app package | Packs `systemtags_sync`; uploaded as an artifact |
| App PHP syntax | Syntax check on the oldest and newest PHP that Nextcloud 33 supports (8.2 and 8.5) |
| App coding standard | The Nextcloud coding standard (php-cs-fixer) |
| App tests | PHPUnit for both apps against Nextcloud 33 and `master`, each on SQLite, PostgreSQL and MariaDB |
| Desktop client end-to-end test | The end-to-end test above |
| CI passed | Succeeds only when every job above succeeded; the one check the branch rules of `main` require |

## Releases

The two apps are released separately, each with the version in its `appinfo/info.xml`. To release
one, raise that version on `main`, wait for CI, then run the "App release" workflow
(`.github/workflows/app-release.yml`) in the Actions tab and pick the app. It builds the archive,
checks it, and creates the tag `<app>-v<version>` with a GitHub release that holds the archive and
its checksum. Pull requests that touch the packaging run the same build and checks without
releasing.

### App Store signing

The workflow assumes, per app:

- the app's certificate from Nextcloud in `certificates/<app>.crt`. Both apps have one, issued
  through [nextcloud/app-certificate-requests](https://github.com/nextcloud/app-certificate-requests);
- the matching private key, unencrypted, in the repository secret `<APP>_SIGNING_KEY`, for
  example `SYSTEMTAGS_SYNC_SIGNING_KEY`.

It then checks that the key belongs to the certificate and adds `<archive>.sig` to the release:
the signature over the archive that the App Store asks for when a release is uploaded. Dry runs
sign as well; pull requests do not. An app without a certificate is released unsigned. Uploading
to the App Store is not part of the workflow.

How to get a certificate and publish a release is described in the
[App Store developer documentation](https://nextcloudappstore.readthedocs.io/en/latest/developer.html).
