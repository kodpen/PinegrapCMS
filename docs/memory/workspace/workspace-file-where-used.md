---
name: workspace-file-where-used
description: The Workspace part of the file manager's "Where used" (ws_file_usage(), files.php): what it reads, who sees what, how a message is named (a direct message by the other person, #13594)
---

## What does it read?
- `ws_file_usage()` (includes/workspace/files.php) reads by id, not by name: the messages that carry the file (`ws_messages.file_id`, `idx_file`; a discussion's decision, note or task copied into its channel carries it too) and the messages and tasks that tag it (`<#file:ID>`, `ws_refs` through `ws_record_refs()`, `idx_ref`). A message that does both is listed once, as carrying it.
- `ws_file_usage_groups()` makes "Workspace messages" and "Workspace tasks", each linking to the item. At most 40 messages and 40 tasks; one more sets `truncated`. The rest of the pane: `platform/file-manager-where-used.md`.

## Who sees what?
- Only channels the person may read (`ws_can_read_channel()`) and tasks they may see (`ws_can_see_task()`) are listed or counted (`workspace-module-decisions.md`): seeing a channel's folder does not open its messages.
- Not counted: notes, a name pasted as plain text, earlier versions of an edited file (`ws_file_edits`), forwards, deleted messages.

## How is a message named?
- The item's name is where it was written, by `ws_record_ref_where()` (refs.php, pure), as the record's Workspace drawer names it: a channel by its name; a direct message, whose `ws_channels` row has no name, by the other person (`ws_direct_other_id()` + `ws_person_name()`), else "Direct message". Read once per channel.
- The writer is read by `sender_kind` (`ws_record_ref_sender()` with `ws_record_ref_senders()`): an application's, a guest's or an e-mail's message names its own row, not the team member with that user id.
- Why: a file sent in a direct message was listed under an empty name, and the carrying messages named their writer by `sender_id` alone (issue #13594, PR #13634). The tagging ones got the same names in #13591.

## Where are the tests?
- `tests/workspace_record_tags_test.php`: `ws_record_ref_where()`, `ws_record_ref_sender()`, and the source pin that `ws_file_usage()` names its carrying messages through them.
- `tests/workspace_upload_refusals_test.php`: the groups, and nothing read without a member or a file.
