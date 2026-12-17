---
name: workspace-file-groups-delete
description: Files sent together: deleting a head or a member, Delete for me on a head, one file taken out (twice), forward and pin of a group
module: ws_file_groups
---

## What does deleting a group's message do?
- Deleting the head (panel `ws_delete`, `DELETE /workspace/messages/{id}`) deletes its members too (`ws_file_group_message_deleted()`).
- A head left with no file, no words and no member after a member's delete is deleted too.
- Each file deleted with its head, and a head emptied that way, clears what `ws_message_delete()` clears (`ws_file_group_traces_clear()`): `ws_refs`, a table's card, link previews, the search entry, its inbox lines through `ws_inbox_delete()`, highlights, a decision's copy. Before the file-groups hunt they were emptied by a bare update and their inbox lines stayed, so an app's inbox sync never heard they went.

## What does Delete for me do on a head?
- It hides the head and every file of its group for that reader (`ws_file_group_hide_ids()` in `ws_message_hide()`, panel and API). Before #12370 the files, drawn in the head, stood alone in the conversation once it was hidden.
- A file joining a head already hidden is hidden for the same readers: `ws_file_group_mark()` copies the head's `ws_message_hides` rows. Before, a file sent after the head was hidden stood alone for that reader.

## How is one file taken out?
- `ws_delete` with `file: 1` (`ws_file_group_take_out()`, by `ws_file_group_take_out_plan()`): a member or a message alone is deleted as a message; the head gives up its file (`file_id` 0) and keeps its words, reactions and replies; a head with no words and no other file is deleted.
- A message whose file is gone already (a second click, another screen) is left as it is and the call answers ok. It used to delete the whole head, its words and every other file (#12370).

## How are a group forwarded and pinned?
- `ws_forward_pick()` takes every file of a chosen file's group (`ws_forward_pick_groups()`), in the order chosen; the 20-message bound counts the files.
- Pinning a member pins its head. The pin bar's line: `workspace-file-groups-screen.md`.
- Search and the Files tab keep one row per file.
