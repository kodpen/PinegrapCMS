---
name: workspace-file-address-gate
description: Who get_file.php serves a Workspace channel's or note's file to by its address (#11476): readers of the channel or note; staff never by rank; users left to the folder's view right
module: workspace_file_gate
---

## Who opens a channel's file by its address?
- `pg_ws_channel_file_verdict()` (`includes/fn/workspace_file_gate.php`, asked by `pg_file_open()`) for a file in a channel's folder (`ws_channels.folder_id`).
- `open` for a reader of the channel - the team (Workspace right, not "Not in the team") for a public channel; a member for a private channel, guest room, mailbox room or direct message; staff who opened a private channel or guest room for inspection while no staff member is in it (never a mailbox room or direct message, `direct-messages.md`).
- Anyone else: staff `refuse` (404), a user or a visitor `folder` (the folder's private access; a view right an administrator gave by hand on Edit User stays theirs).
- A user out of the team (Workspace right taken, or "Not in the team") who is still among the channel's members: `refuse`. Their view right on the folder is the channel's, kept while they are out of the team (#14652).
- In the team is `pg_ws_file_team()`, the same answer as `ws_rights()['member']`.
- A discussion's file sits in its channel's folder (`ws_store_file_bytes()`), so it follows the channel's readers, not the discussion's people.

## Who opens a note's file by its address?
- A channel's own note (`owner_channel_id`) is asked as a file of that channel: its readers open it, the whole team for a public channel's note, as `ws_note_access_of()` lets them read it. Before, only the channel's members did, and the team outside a public channel got 404 or 403 for the pictures of a note it reads.
- A person's note shared in a public channel opens to the team as above. Otherwise `pg_ws_note_file_verdict()`: staff only while they read the note (owner, a person it is shared with, a member of a channel it is shared in); anybody else the folder. Out of the team (`pg_ws_file_team()`) staff and a user who reads the note are refused. The notes lock check runs after it.

## What does a refused person get?
- 404 "does not exist" with `Cache-Control: no-store`, for the channel, old `ws-` attachment, note and notes-lock refusals alike: the answer is for one person on a file address a CDN may cache by its extension, and a kept 404 would reach the readers.
- A visitor not signed in is left to the folder and sent to sign in; an old `ws-` attachment (no folder) answers them 404.

## Why?
- Before #11476 the folder alone decided, and staff pass every private folder (`check_private_access()`), so a manager opened any private channel's, mailbox's or note's file by its address, against "Admins do not see private channel content" (`workspace-module-decisions.md`) and "administrators get nothing by rank" (`workspace-notes.md`).
- A manager made a user stayed in their private channels with no view right on the folder (`ws_folder_grant()` gives it to users only), and their own channel's pictures answered 403; a member is now asked by membership.

## Where are the tests?
- `tests/workspace_channel_file_gate_test.php`: both verdicts and that `pg_file_open()` asks them.

## And the folder in the File Manager?
- It is shown to whoever these verdicts let open its files: `docs/memory/core/folder-shown-to-who-opens-its-files.md`.
