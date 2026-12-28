---
name: workspace-file-groups-limits
description: Files sent together: the bounds of a group (10 files, 10 minutes), what never joins one, what was left out, what the screens description asked and is not done, how the close-out was tried
module: ws_file_groups
---

## What bounds a group?
- At most 10 files (`WS_FILE_GROUP_MAX`); the eleventh is posted alone and heads a new group, which the next files join.
- A file joins only a head under 10 minutes old (`WS_FILE_GROUP_SECONDS`), of the same writer, in the same channel or discussion.
- Never a head at or below the channel's floor (`ws_channel_floor()`, a Clear after it): the head is in an earlier version. `ws_file_group_head()` passes the floor as the sender's `floor` to `ws_file_group_check()`. Before, a Clear in the middle of a send drew the head back above the clear and the versions' counts missed the file.
- A refused group mark never loses a file: it is posted alone (`workspace-file-groups.md`).

## Does the rate limit count a group once?
- Yes: `ws_rate_limited()` (`messages.php`, twenty messages a minute) counts with `ws_messages_typed_lately()`, which appends `ws_file_group_counted_sql()`, so a group counts once, by its head, and a file sent alone counts as one. Before, each file counted and a send of more than 20 files within a minute had its later files refused.
- A group holds at most 10 files, so a send of 25 files counts 3 (two full groups and a group of 5).

## What never joins a group?
- A voice recording, a `/create` command's file and a forwarded file: each is a message alone. Forward takes a chosen file's whole group, but posts each file without `file_group`.
- A file sent alone writes nothing: the head is marked when the second file arrives.

## What was left out on purpose?
- Architect (2026-11-28), with the owner's choice of the column (poll 255, `workflow/decisions-made-schema-56.md`): no backfill of messages stored before step 11.0.291; no adding a file to a group later; no reordering; no title for a group.
- "Send later" with a waiting file stays refused ("A file cannot be sent later…", `workspace-editor-pasted-files.md`).
- A message still carries one file, so the Files tab, file addresses, reads by message id and the webhook per message did not change.

## What did the screens description ask that is not done?
- A reply's quote of a grouped head without words should read "N files" with the first picture's thumb; it still reads as a quote of the head's own file. The pin bar does it (`ws_file_group_face()`, `workspace-file-groups-screen.md`).

## How was the close-out tried?
- FG5 (2026-11-28): sends of 2, 5 and 12 files, a file manager copy among them, and a phone, were to be tried on `dev.pinegrap.com`. The closing session had no sign-in there, so its PR names them as not tried; the unit tests of FG1 to FG4 (`tests/ws_file_groups*_test.php`) hold the server and the wiring.
