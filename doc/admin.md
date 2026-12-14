<!--
  - SPDX-FileCopyrightText: 2026 Personal tags contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Server admin guide

The project has two Nextcloud apps. They are independent: install `personal_tags` for personal
tags, `systemtags_sync` for synchronizing system tags, or both.

| App | Needed for |
| --- | --- |
| `personal_tags` | Personal tags in the Files web interface, and their synchronization with desktop clients |
| `systemtags_sync` | Synchronizing system tags (the collaborative tags of the Files app) with desktop clients |

Both support Nextcloud 33 to 36.

## Installing

Each release on the [releases page](https://github.com/michael-markl/advanced-tags-for-nextcloud/releases)
is for one app and holds its archive, `<app>-<version>.tar.gz`. Extract it into the server's `apps`
or `custom_apps` directory, then enable the app:

```bash
sudo -u www-data php occ app:enable personal_tags
sudo -u www-data php occ app:enable systemtags_sync
sudo -u www-data php occ systemtags_sync:repair
```

`systemtags_sync` serves nothing to clients until it has recorded the existing tag assignments.
`systemtags_sync:repair` does that at once; otherwise its daily background job does it on its first
run.

To update an app, replace its directory with the new release and run `occ upgrade`.

## Desktop clients

[Tagscloud](https://github.com/michael-markl/tagscloud-desktop) reads the apps' capabilities when it
connects to the server: when it starts, and when it reconnects after it lost the connection. A
client that is running while an app is enabled or disabled notices only then; restarting it is
the reliable way.

Users turn tag synchronization on per account in the client's settings, under "Tags". Hidden system
tags are offered only to admins, who opt in separately: hidden tags can control retention and access
rules.

## Settings

**Case-insensitive search and display:** under Administration settings → Additional settings →
Personal tags, admins set the default with "Case-insensitive tag search and display by default".
Each user can override it in their personal settings. It only changes how the web interface
searches and groups tags; tags are always stored and synchronized with their exact case.

## Push notifications

When [notify_push](https://github.com/nextcloud/notify_push) is installed and enabled,
`personal_tags` tells connected clients about personal tag changes at once. Without it, clients
notice them at their next periodic check. Nothing needs to be configured.

## Background jobs and commands

| App | Job or command | What it does |
| --- | --- | --- |
| `personal_tags` | daily cleanup | Removes tags of files that no longer exist, and change records of untagged files older than 30 days. Clients behind those records do a full sync on their own. |
| `systemtags_sync` | daily repair | Compares its record of system tag assignments with the server's and records every difference: changes made while the app was disabled, lost events, direct database edits. |
| `systemtags_sync` | `occ systemtags_sync:repair` | Runs the repair at once. |
| `systemtags_sync` | `occ systemtags_sync:status` | Shows whether clients can rely on the app, the size of its record and the last repair run. |

## Disabling and removing

| App | When disabled |
| --- | --- |
| `personal_tags` | Tags are kept but not shown. Clients stop synchronizing them once they notice (see [Desktop clients](#desktop-clients)). |
| `systemtags_sync` | Changes are not recorded, and clients stop synchronizing system tags once they notice. After re-enabling, run `occ systemtags_sync:repair`. |

Removing an app (`occ app:remove`) deletes its directory, but neither app drops its database tables,
so personal tags survive a reinstall. System tags themselves belong to Nextcloud and are never
affected.
