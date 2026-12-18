<!--
  - SPDX-FileCopyrightText: 2026 Personal tags contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Architecture

The project makes tags of Nextcloud files available wherever a user works with them: in the Files
web interface and in the file manager of a computer that syncs the files.

```
 Finder / file manager                                    Files web interface
          | xattr                                                  |
          v                                                        v
 +------------------+  OCS API, notify_push  +-----------------------------------+
 |  Tagscloud       | <--------------------> |  personal_tags                    |
 |  desktop client  |                        |  tag storage, change feed, API,   |
 |                  |                        |  Files app filter, view, sidebar  |
 |                  |                        +-----------------------------------+
 |                  |  WebDAV                +-----------------------------------+
 |                  | <--------------------> |  Nextcloud's system tags          |
 |                  |                        |  + systemtags_sync: tag ETags      |
 +------------------+                        +-----------------------------------+
```

| Part | Role | Design |
| --- | --- | --- |
| `personal_tags` | Stores personal tags, shows them in the Files web interface, and provides the API and change feed clients sync against. | [personal-tags.md](personal-tags.md) |
| `systemtags_sync` | Adds an ETag for system tags to every file and folder, so clients notice tag changes without listing every folder. Tags themselves are stored and changed by Nextcloud. | [systemtags-sync.md](systemtags-sync.md) |
| Tagscloud | A fork of the Nextcloud desktop client whose sync engine keeps local tags in step with both kinds of server tags, on Linux and macOS. | [Tagscloud's doc/tag-synchronization.md](https://github.com/michael-markl/tagscloud-desktop/blob/stable/doc/tag-synchronization.md) |

## Goals

- **Personal tags are per user:** visible only to their user, also on shared files.
- **Tags reach the desktop:** tags set in Finder or a Linux file manager reach the server, and tags
  set elsewhere reach the local files, without user action.
- **No tag is lost because of synchronization:** a tag disappears only because a user removed it
  somewhere.

## Non-goals

- Tag colors. Finder colors stay on the local file and are preserved, but not synchronized.
- Windows: it has no local file tags the client could synchronize.
- The macOS File Provider (virtual files) mode. macOS hands Finder tags to the File Provider
  extension itself, so that integration would belong in the extension.
- Nextcloud's legacy personal tags (`oc:tags`). They are not imported or changed.

## Tags on the computer

All tags of a file share one local list (Finder tags, or the comma-separated `user.xdg.tags`
attribute on Linux). A prefix tells which server tag a local tag stands for:

| Local tag | Server side | App |
| --- | --- | --- |
| `Work` | personal tag `Work` | `personal_tags` |
| `shared/Work` | visible system tag `Work` | `systemtags_sync` |
| `hidden/Work` | hidden system tag `Work`; admins only, opt-in | `systemtags_sync` |

Personal tags compare exactly, including case; system tag names compare ignoring case, as Nextcloud
does. Local tags the server cannot take stay local and are reported to the user, and server tags the
computer cannot store are left alone. The client's documentation has the details.

## Tag model of personal tags

- A tag is a non-empty string of at most 255 bytes of UTF-8, normalized to Unicode NFC, without line
  breaks, NUL or commas. Commas are excluded because `user.xdg.tags` is a comma-separated list.
- A tag cannot start or end with whitespace: `user.xdg.tags` trims its entries, and MySQL ignores
  trailing spaces when comparing. Whitespace is what Qt's `QString::trimmed()` removes: ASCII
  whitespace, U+0085 and the Unicode separators (such as U+00A0 and U+3000). Spaces inside a tag
  are allowed.
- Tags are stored and synchronized case-sensitively: `Work` and `work` are different tags. Only
  search and display in the web interface can be made case-insensitive.
- An assignment is a triple (user, file, tag). A file is identified by its Nextcloud file ID, so
  tags follow a file through renames and moves.

Finder may treat tag names case-insensitively in places, for example when suggesting existing tags.
That doesn't change the model: whatever names end up in a file's attribute are synchronized as they
are.

## Why tag sync is part of the client

A separate daemon next to the desktop client was tried first and dropped: the client keeps its sync
database exclusively locked, so a daemon can neither see which files are being synced nor map them
to file IDs reliably. Tag synchronization therefore runs in the client's sync engine, after each sync
run.

## Security and privacy

- All API endpoints of `personal_tags` check that the user can access the file before reading or
  writing, and answer `404` otherwise, so they never confirm that an inaccessible file exists.
- One user's personal tags are never returned to another user, also not through WebDAV properties of
  shared files.
- `systemtags_sync` adds no access logic: a client sees exactly what Nextcloud's own WebDAV listing
  shows it. Hidden system tags are only served to admins.
- The desktop client uses the account it already has, and changes only the tag attributes of local
  files, never their content.
