<!--
  - SPDX-FileCopyrightText: 2026 Personal tags contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Personal tags app: design

The `personal_tags` app stores per-user file tags, adds them to the Files web interface and provides
the API and change feed that clients sync against. The tag model and how the app fits with the
desktop client are in [architecture.md](architecture.md); installing and configuring it in
[admin.md](admin.md).

## Storage

| Table | Columns | Purpose |
|---|---|---|
| `personal_tags_assignments` | `user_id`, `file_id`, `tag`, `tag_folded_hash` | the tags; unique over (`user_id`, `file_id`, `tag`); indexes on (`user_id`, `tag`), (`user_id`, `tag_folded_hash`) and (`file_id`) |
| `personal_tags_changes` | `user_id`, `file_id`, `revision` | the latest revision at which the tags of a file changed for a user; unique over (`user_id`, `file_id`); index on (`user_id`, `revision`) for the change feed |
| `personal_tags_counters` | `user_id`, `revision`, `purged_revision` | the latest revision handed out for a user, and up to which revision change records may have been purged |

Exact comparisons, including the unique index, use the `tag` column. Nextcloud
creates its MySQL and MariaDB tables with `utf8mb4_bin` (or `utf8_bin`), which
compares bytes but ignores trailing spaces; since tags cannot end with a space,
that comparison is exact. PostgreSQL and SQLite compare exactly anyway.

- `tag_folded_hash` is the SHA-256 of the tag's full Unicode case folding
  (`mb_convert_case($tag, MB_CASE_FOLD)`, then NFC), used for case-insensitive
  search. Only the hash is stored because folding can make a tag longer
  (`ß` becomes `ss`).

The test suite runs against SQLite, PostgreSQL and MariaDB.

Every change of a user's tags on a file, in one transaction:

1. increments the user's counter,
2. updates the assignments,
3. stores the new revision for (`user_id`, `file_id`) in `personal_tags_changes`.

Because only the latest revision per file is kept, the change log stays as
large as the number of tagged files, not the number of changes. A file whose
last tag was removed keeps its row, so clients learn about the removal.

## Change feed

`GET .../changes?since=<revision>&limit=<n>` returns the files whose tags
changed after `since`, ordered by revision, each with its full current tag
list, and the revision to continue from. `since=0` returns all tagged files,
which is how a client does its first full sync.

The revision to continue from is the last returned one, never the user's
counter: a change committed between reading the records and reading the
counter would otherwise be skipped. Revisions are handed out under a row lock
on the user's counter, so they are committed in order.

The feed covers the user's own tag data, also for files the user can no
longer access; it never contains other users' data.

Rows of files without tags may be purged after some time. A client whose
`since` is older than the oldest purge gets `410 Gone` and does a full sync.

The feed is what makes server-side changes visible to clients. Nextcloud does
not change ETags when tags change, so the desktop client's normal change
detection cannot see them; the app does not depend on it.

## Push notifications

When the [notify_push](https://github.com/nextcloud/notify_push) app is
installed, the app also announces tag changes over its WebSocket, so clients
don't have to wait for their next poll. notify_push supports messages from
other apps: an app pushes an event to its `notify_custom` channel with a
target user, a message name and an optional JSON body, and notify_push sends
the text `<message> <body>` to that user's connected clients. Custom messages
are not debounced.

- After each request that changed tags, the app sends one message per affected
  user: `personal_tags_changed {"revision": <latest revision>}`. A request that
  changes many files still sends one message, not one per file.
- A client that already has that revision ignores the message, so a client
  that made the change itself does nothing extra.
- notify_push is optional. The app uses it only when notify_push is installed
  and enabled. Its queue class (`OCA\NotifyPush\Queue\IQueue`) is internal to
  notify_push, so the app checks that it exists and stays a soft dependency.
  Without notify_push, clients rely on polling alone.

## API

OCS endpoints under `/ocs/v2.php/apps/personal_tags/api/v1`, all for the current
user:

| Method and path | Purpose |
|---|---|
| `GET /tags` | the visible tags, each with its number of files |
| `GET /tag-files?tag=&limit=&offset=` | the files with a tag, for the view; the tag is a query parameter because tag names may contain slashes |
| `GET /files/{fileId}/tags` | the tags of a file and its revision |
| `PATCH /files/{fileId}/tags` | body `{"add": [...], "remove": [...]}`; returns the new tags and revision |
| `POST /files/tags` | body `{"fileIds": [...]}`; the tags of several files at once |
| `GET /changes?since=&limit=` | the change feed; `410` if records after `since` were purged |
| `GET /settings`, `PUT /settings` | the user's case setting: `{"choice": "default" \| "on" \| "off"}` |
| `PUT /settings/default` | the admin default: `{"caseInsensitive": bool}`; admins only |

`PATCH` applies additions and removals atomically on the server. A client
therefore never has to send a full tag list based on a possibly outdated read,
and two clients that change different tags of the same file at the same time
cannot overwrite each other.

Every endpoint first checks that the user can access the file
(`IRootFolder::getUserFolder($user)->getFirstNodeById($fileId)`) and answers
`404` otherwise, so the API never confirms that an inaccessible file exists.

The app also adds a read-only WebDAV property,
`{https://github.com/michael-markl/advanced-tags-for-nextcloud/ns/personal-tags}personal-tags`,
holding the user's tags of a file as a JSON array, through a Sabre plugin
registered in `appinfo/info.xml` (which requires the app type `dav`), with
preloading for folder listings. The Files web interface reads tags through it;
the desktop client does not use it. The app advertises its API version
as a capability, which the desktop client checks.

## Visible tags

A tag is visible if at least one file the user can access has it. A user can
lose access to a tagged file, for example when a share is removed, so the
plain list of distinct tags is not enough. `GET /tags` checks for each tag the
user's files with that tag until it finds an accessible one.

A daily background job removes assignments of files that no longer exist in
the file cache, and change records of files without tags that are older than
30 days. Tags of files a user merely cannot access at the moment are kept,
because access can come back (a share is restored, an external storage is
reachable again).

## Case-insensitive search and display

The setting **"Case-insensitive tag search and display"** controls how the web
interface and its endpoints treat case. It never affects storage, the change
feed or synchronization.

- Admins set the default in the admin settings; it is off unless changed.
- Each user can choose "use the default", "on" or "off" in their personal
  settings. A user's choice overrides the default.

| | Setting off | Setting on |
|---|---|---|
| `GET /tags` | one entry per exact tag | one entry per case-folded tag, with all variants listed; shown under its most used variant (ties: the first in sort order); the count includes files with any variant |
| `GET /tag-files`, list filter, "Personal tags" view | files with exactly this tag | files with any variant of this tag |
| Sidebar tab | a file's tags as stored | a file's tags as stored; adding a tag that differs only in case from one the file already has is treated as already present |
| Tag suggestions while typing | exact | variants grouped |

A file can carry two variants such as `Work` and `work`, for example when they
were set on different devices. The setting only changes how they are found and
grouped; both stay stored.

## File lifecycle

- **Deleted files:** assignments stay while a file is in the trash bin, since
  it keeps its file ID and can be restored. A listener on cache removal
  deletes them when the file is deleted for good.
- **Copies:** a copy gets a new file ID and no tags. If a local copy keeps its
  extended attributes, the desktop client uploads them like any other new tag.
- **Users:** a listener removes all data of a deleted user.

## Files web interface

The app supports Nextcloud 33 and newer: Nextcloud 33 moved the Files app to
`@nextcloud/files` 4 and Vue 3, whose filter and sidebar APIs differ from
Nextcloud 32's. The integration uses the public frontend APIs of
`@nextcloud/files`, as the system tags app does for collaborative tags:

| Feature | API |
|---|---|
| tags in folder listings | `registerDavProperty()` |
| filter a listing by tag | `registerFileListFilter()` |
| "Personal tags" view with all files of a tag | `Navigation.register(new View(...))` |
| show and edit the tags of a file | `registerSidebarTab()` |

Details:

- The **filter** offers the visible tags. With case-insensitive display it
  matches a file if the file has any of the entry's variants, as returned by the
  server, so the browser never needs its own case folding.
- The **view** shows one virtual folder per visible tag. The Files app requires
  an ID for folders below a view's root; tag folders get a negative number
  derived from the tag name, which never clashes with file IDs.
- The **sidebar tab** adds and removes tags with `PATCH`. With case-insensitive
  display, adding a tag that differs only in case from one the file has does
  nothing. It is not shown on public share pages, since tags are personal.
- Page sizes are at most 500: Nextcloud's dispatcher rejects a controller
  parameter named `limit` above 500 with an empty `400`.
