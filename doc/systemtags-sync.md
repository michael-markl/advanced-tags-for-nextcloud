<!--
  - SPDX-FileCopyrightText: 2026 Personal tags contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Sync support for system tags: design

Status: implemented in `server_apps/systemtags_sync/` (server app `systemtags_sync`) and in the desktop client.

Nextcloud's system tags (the collaborative tags of the Files app) can be read and changed over
WebDAV, but changing them does not change any ETag. A sync client therefore cannot notice a tag
change without listing every folder. This app adds a second ETag per file and folder that changes
when the system tags of the node or of anything below it change. The desktop client compares it
next to the normal ETag, lists only folders where one of them changed, and reads the tags from that
listing.

No change to Nextcloud itself is needed.

## Goals and non-goals

Goals:

- A system tag change on the server reaches the desktop client without any content change and
  without listing unchanged folders.
- The cost of a change does not depend on the number of users, shares or ACL rules.
- No new access logic: a client sees exactly what core's WebDAV listing shows it.
- Changes of hidden system tags do not make non-admin clients list folders.

Non-goals:

- Storing tags: core does that. The app only observes changes.
- An API to change tags: clients use core's `systemtags` and `systemtags-relations` WebDAV API.
- Tag colors.
- Per-user data such as favorites, shares or personal tags (see [personal-tags.md](personal-tags.md)
  for the latter).

## Contract for clients

Capability, per requesting user:

```json
"systemtags_sync": { "api-version": 1, "ready": true, "hidden-tags": false }
```

- `ready` turns true after the app has built its copy of the existing tag assignments (see
  [Lifecycle](#lifecycle)). Clients use the properties only while it is true.
- `hidden-tags` is true for admins, who can see and assign hidden tags.

WebDAV properties on every node below `remote.php/dav/files/<user>/`, namespace
`https://github.com/michael-markl/advanced-tags-for-nextcloud/ns/systemtags-sync` (prefix `st`):

| Property | Changes when |
| --- | --- |
| `st:systemtags-etag` | a user-visible system tag is assigned to or removed from the node or a node below it, or such a tag is renamed, deleted, or switched between visible and hidden |
| `st:hidden-systemtags-etag` | the same for hidden system tags; served to admins only |

The value of a node whose tags never changed is empty. A folder with mounts below it (received
shares, group folders, external storages) combines its own value with the values of those mounts,
the way core combines normal ETags, so a change inside a received share also changes the
recipient's folders above the mount point.

Moves, new shares and permission changes do not change these values: core's normal ETag already
covers them, and clients compare both.

The tags themselves come from core's `nc:system-tags` property in the same listing.

## Server app

### Data

```
systemtags_sync_etags        fileid (PK) | etag | hidden_etag
systemtags_sync_assignments  fileid | tagid (PK both)
```

- `systemtags_sync_etags` holds the values of nodes that changed. A missing row means empty values.
- `systemtags_sync_assignments` mirrors core's assignments of files. Core deletes a tag's
  assignments before it announces the deletion, so the mirror is the only way to know which files
  lost the tag. It is also the reference for the repair job.

### Recording a change

Listeners:

| Event | Action |
| --- | --- |
| `TagAssignedEvent`, `TagUnassignedEvent` (also fired by the bulk `setObjectIdsForTag`) | Update the mirror; propagate for the files, in the column matching each tag's visibility. |
| `ManagerEvent::EVENT_UPDATE` | If the name changed: propagate for the tag's files (mirror). If the visibility changed: propagate both columns. |
| `ManagerEvent::EVENT_DELETE` | Propagate for the tag's files (mirror), then drop them from the mirror. |

Propagation of a set of file IDs:

1. Look up storage and path of each file in the file cache.
2. Collect the paths of the file and all its ancestors in that storage. In the group folders'
   shared storage, stop at the folder's own root (`__groupfolders/<id>`) and skip versions and
   trash, like core's propagator; otherwise every change in any group folder would update the same
   rows.
3. Resolve the paths to file IDs (storage plus path hash), insert missing rows, and set one fresh
   `uniqid()` in the affected column of all of them.

Shares need no special handling: a share is a view into the owner's storage, so the shared folder is
one of the ancestors. Moves between storages keep the file ID.

### Serving the values

A Sabre plugin answers the two properties. For a listing it loads the values of the folder and its
children with one query. For a folder with mounts below it (from the request user's mount manager)
it returns `md5(own value :: relative mount path/mount root value :: …)`, sorted by path, and the
plain value otherwise. The hidden property is only answered for admins.

### Background job and commands

- `Repair` (daily) compares the mirror with core's assignments, tag by tag and in pages. Every
  difference is propagated and corrected in the mirror. This catches events lost in crashes,
  changes while the app was disabled, and direct database edits. Its first complete run after
  installation fills the mirror and sets `ready`. It also removes rows of files that no longer
  exist.
- `occ systemtags_sync:repair` runs the same at once, for example right after installing or
  re-enabling the app.
- `occ systemtags_sync:status` shows readiness, mirror size and the last repair run.

### Lifecycle

| Situation | Behaviour |
| --- | --- |
| Install | Tables are created. `ready` is false until the first repair run. |
| Disabled | Nothing is recorded; the capability is gone, so clients stop relying on the properties once they reconnect (see [admin.md](admin.md#desktop-clients)). |
| Re-enabled | Changes made meanwhile are unknown until the next repair run, or at once with `occ systemtags_sync:repair`. |
| Removed | Nextcloud deletes the app's directory but keeps its tables; clients fall back to not synchronizing system tags. |

## Desktop client

Tagscloud uses this contract to synchronize system tags as local `shared/` and `hidden/` tags; see
[architecture.md](architecture.md#tags-on-the-computer) for the local form and
[Tagscloud's doc/tag-synchronization.md](https://github.com/michael-markl/tagscloud-desktop/blob/stable/doc/tag-synchronization.md#system-tags)
for change detection, reconciling, writes and the settings.

## Tests

- Server app: propagation in home folders, shares and group folder paths; mount combination for a
  share recipient; visible versus hidden; tag rename, deletion and visibility change; repair after a
  direct database change; capability per user; the WebDAV properties.
- Client: see the client's documentation.
- End to end (`e2e/test_desktop_client.py`): a system tag assigned on the server without content
  change appears locally as `shared/Name`; local `shared/` additions, removals and new tags reach
  the server; a server-side rename becomes a local rename; an admin with hidden tags enabled gets
  and changes `hidden/` tags, and a non-admin sees none.
