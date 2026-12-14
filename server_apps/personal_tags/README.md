<!--
  - SPDX-FileCopyrightText: 2026 Personal tags contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Personal tags

Nextcloud app (`personal_tags`) that stores per-user file tags, adds them to the Files web interface
and provides the API that clients sync against. Installing and configuring:
[admin guide](../../doc/admin.md). Design: [doc/personal-tags.md](../../doc/personal-tags.md).

## Build

```bash
npm ci
npm run build
```

The build writes `js/` and `css/`, which the app loads; they are not committed. To pack the built
app into `build/personal_tags-<version>.tar.gz`:

```bash
sh scripts/package.sh
```

## Develop

Link this directory into a server's `apps/` or `custom_apps/` as `personal_tags`, then:

```bash
php occ app:enable personal_tags
```

Frontend tests and type check:

```bash
npm test
npm run typecheck
```

Backend tests, with a Nextcloud server checkout whose instance has the app enabled. The server's
test base class cleans the instance's data directory, so use an instance without data you need.
`CONFIG_DIR` (relative to the server root) selects another configuration, for example one that uses
PostgreSQL or MariaDB:

```bash
NEXTCLOUD_ROOT=/path/to/server /path/to/server/vendor-bin/phpunit/vendor/bin/phpunit -c phpunit.xml
```

Coding style:

```bash
NEXTCLOUD_ROOT=/path/to/server php /path/to/server/vendor-bin/cs-fixer/vendor/bin/php-cs-fixer fix
```
