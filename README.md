# Advanced tags for Nextcloud

Tags for Nextcloud files that reach the desktop: personal file tags, synchronized with
Finder tags on macOS and `user.xdg.tags` on Linux, and sync support for Nextcloud's
collaborative system tags.

The project has three components:

| Component | Path | What it is |
| --- | --- | --- |
| Personal tags | [`server_apps/personal_tags/`](server_apps/personal_tags/README.md) | Nextcloud server app (`personal_tags`) |
| System tags sync | [`server_apps/systemtags_sync/`](server_apps/systemtags_sync/README.md) | Nextcloud server app (`systemtags_sync`) |
| Tagscloud | [`tagscloud-desktop/`](https://github.com/michael-markl/tagscloud-desktop) | Desktop client for Linux and macOS (git submodule) |

See [doc/design.md](doc/design.md) for the overall design.

## Personal tags (`server_apps/personal_tags/`)

A Nextcloud app (33 and newer) that stores per-user file tags and adds them to the
Files web interface: filter, "Personal tags" view, sidebar tab and settings. It
provides the API and change feed that clients sync against. PHP and TypeScript.

## System tags sync (`server_apps/systemtags_sync/`)

A Nextcloud app that adds a system tag ETag to every file and folder, so sync clients
notice changes of system tags (the collaborative tags of the Files app) without
listing every folder. PHP. See [doc/systemtags-sync.md](doc/systemtags-sync.md).

## Tagscloud (`tagscloud-desktop/`)

An unofficial fork of the Nextcloud desktop client with personal and system tag
synchronization built into its sync engine, for Linux and macOS. It keeps personal
tags in step with the server and shows system tags locally as `shared/Name`. C++ and
Qt. Downloads are on its
[releases page](https://github.com/michael-markl/tagscloud-desktop/releases). Its
[`doc/personal-tags.md`](https://github.com/michael-markl/tagscloud-desktop/blob/stable/doc/personal-tags.md)
describes the client side.

It is a git submodule: clone with `git clone --recurse-submodules`, or run
`git submodule update --init` in an existing clone. The submodule follows the client's
`stable` branch and is pinned to a release tag. To move it to a newer release, for
example `v35.0.5-tagscloud.3`:

```sh
git -C tagscloud-desktop fetch --tags origin
git -C tagscloud-desktop checkout v35.0.5-tagscloud.3
git add tagscloud-desktop
```

## Releases

The two apps are released separately, each with the version in its `appinfo/info.xml`. To
release one, raise that version on `main`, wait for CI, then run the "App release" workflow
in the Actions tab and pick the app. It builds the archive, checks it, and creates the tag
`<app>-v<version>` with a GitHub release that holds the archive and its checksum.

## End-to-end test

[`e2e/run.sh`](e2e/run.sh) builds `tagscloudcmd`, the command-line client of Tagscloud,
from `tagscloud-desktop`, starts Nextcloud 33 with both server apps in a container, and runs
[`e2e/test_desktop_client.py`](e2e/test_desktop_client.py): tags changed locally
and on the server, merged, kept across downloads, and picked up by a second
client, plus system tags as `shared/` tags and hidden tags for an admin. It needs
Docker (or `CONTAINER=podman`) and python3 on Linux, and runs in CI as the
"Desktop client end-to-end test" job.

## License

The server apps are licensed under AGPL-3.0-or-later, see
[LICENSES/AGPL-3.0-or-later.txt](LICENSES/AGPL-3.0-or-later.txt).
tagscloud-desktop keeps the Nextcloud desktop client's license, GPL-2.0-or-later.
