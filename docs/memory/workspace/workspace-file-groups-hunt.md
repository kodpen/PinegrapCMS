---
name: workspace-file-groups-hunt
description: Bug hunt of channel file groups (2026-12-18): a reply's file manager copy kept its answer, a file answering another message joins no group; what read clean, what was left
module: ws_file_groups
---

## What did the hunt fix?
- A reply sent with a copy from the file manager (paperclip, "From the file manager") lost the message it answered: `uploadFiles()` sent no `parent_id` to `ws_library_attach`, which took none. Both now pass it; the server checks it with `ws_message_parent_check()` as `ws_attach` does and posts the copy alone when the parent is gone.
- A file answering another message than its head joined the group, and its answer was hidden inside the head (an API caller sending files with two `parent_id`s). `ws_file_group_check()` now also asks the head's `parent_id` to equal the file's; such a file is posted alone and heads a group of its own; the API too (`POST …/files` with `group`), where a file without `parent_id` answers what the head answers (`api/api-file-form-part-write.md`).
- Tests: `tests/ws_file_groups_reply_test.php`.

## What read clean?
- The three doors (`ws_attach`, `ws_library_attach`, `POST …/files`) all go through `ws_file_group_head()`; size is checked by `ws_upload_check()` on each; the 10-file bound and the 10-minute window are server-side only.
- `follow` and the hold: the eleventh file, a refused last file, Cancel (`ws_file_group_done`, released only by the head's writer).
- Delete of a head or a member, one file taken out, Delete for me on a head, a file joining a hidden head.
- Reads: page, around, since, Load older, versions and the guest page (`ws_file_group_whole()` with the page's own filter); counts by `ws_file_group_counted_sql()`.
- Direct messages: the group actions are in `ws_direct_action_classes()`; a member rings nobody.
- File names are drawn as text in `workspace.js` and `workspace_guest.js`; the screen's strings go through `t()`.

## What was left?
- Two sends racing on one head can pass the 10-file bound by one (the count is read before the write); not worth a lock.
- A reply's quote of a grouped head still reads as the head's own file (`workspace-file-groups-limits.md`).
