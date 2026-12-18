<!--
  - SPDX-FileCopyrightText: 2026 Personal tags contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Advanced tags for Nextcloud

Tags for Nextcloud files that reach the desktop:

- **Personal tags:** labels on files that only you see, also on shared files. Filter folders by
  them, list all files with a tag and edit them in the Files web interface.
- **Desktop sync:** personal tags and Nextcloud's collaborative system tags are kept in step with
  Finder tags on macOS and `user.xdg.tags` on Linux. System tags appear locally as `shared/Name`.

| Component | What it is |
| --- | --- |
| [`server_apps/personal_tags/`](server_apps/personal_tags/README.md) | Nextcloud app (`personal_tags`): stores personal tags, adds them to the Files web interface and provides the API clients sync against |
| [`server_apps/systemtags_sync/`](server_apps/systemtags_sync/README.md) | Nextcloud app (`systemtags_sync`): lets sync clients notice changes of system tags |
| [`tagscloud-desktop/`](https://github.com/michael-markl/tagscloud-desktop) | Tagscloud, an unofficial fork of the Nextcloud desktop client that synchronizes both kinds of tags (git submodule) |

## Getting started

- **Server admins:** install the two apps from the
  [releases page](https://github.com/michael-markl/advanced-tags-for-nextcloud/releases); see
  [doc/admin.md](doc/admin.md).
- **Users:** install Tagscloud from
  [its releases page](https://github.com/michael-markl/tagscloud-desktop/releases), then turn on
  tag synchronization in the account's settings under "Tags".
- **Contributors:** see [doc/development.md](doc/development.md).

## Documentation

| Document | Content |
| --- | --- |
| [doc/admin.md](doc/admin.md) | Installing, configuring and removing the server apps |
| [doc/architecture.md](doc/architecture.md) | How the apps and the desktop client work together, tag model, security |
| [doc/personal-tags.md](doc/personal-tags.md) | Design of the `personal_tags` app: storage, change feed, API, web interface |
| [doc/systemtags-sync.md](doc/systemtags-sync.md) | Design of the `systemtags_sync` app and its contract for clients |
| [doc/development.md](doc/development.md) | Building, testing, CI and releases |
| [Tagscloud's `doc/tag-synchronization.md`](https://github.com/michael-markl/tagscloud-desktop/blob/stable/doc/tag-synchronization.md) | How the desktop client synchronizes tags |

## License

The server apps are licensed under AGPL-3.0-or-later, see
[LICENSES/AGPL-3.0-or-later.txt](LICENSES/AGPL-3.0-or-later.txt). Tagscloud keeps the Nextcloud
desktop client's license, GPL-2.0-or-later.
