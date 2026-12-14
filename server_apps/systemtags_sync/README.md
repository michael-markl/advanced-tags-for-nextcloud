<!--
  - SPDX-FileCopyrightText: 2026 Personal tags contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Sync support for system tags

Nextcloud app (`systemtags_sync`) that adds a system tag ETag to every file and folder, so sync
clients notice changes of system tags without listing every folder. Installing and configuring:
[admin guide](../../doc/admin.md). Design: [doc/systemtags-sync.md](../../doc/systemtags-sync.md).

## Build

The app needs no build step. To pack it into `build/systemtags_sync-<version>.tar.gz`:

```bash
sh scripts/package.sh
```

## Develop

Link this directory into a server's `apps/` or `custom_apps/` as `systemtags_sync`, then:

```bash
php occ app:enable systemtags_sync
php occ systemtags_sync:repair
```

Tests, with a Nextcloud server checkout whose instance has the app enabled:

```bash
NEXTCLOUD_ROOT=/path/to/server "$NEXTCLOUD_ROOT/vendor-bin/phpunit/vendor/bin/phpunit" -c phpunit.xml
```

Coding style:

```bash
NEXTCLOUD_ROOT=/path/to/server php /path/to/server/vendor-bin/cs-fixer/vendor/bin/php-cs-fixer fix
```
