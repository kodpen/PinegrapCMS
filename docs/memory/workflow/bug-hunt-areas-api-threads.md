---
name: bug-hunt-areas-api-threads
description: Bug hunt of the external API's Workspace discussions, scheduled messages and note versions (includes/workspace/api_threads.php, PR #13657): the two faults fixed and what read clean
---

## What did the hunt read?
- `includes/workspace/api_threads.php`: discussions (start, list, join, leave, follow), scheduled messages (list, create, update, send, delete), status updates and check-ins, note versions; with the helpers they call in `threads.php`, `scheduled_messages.php` and `notes.php`.

## What did it fix?
- A message scheduled in a direct message or a mailbox room was reached by id: delete answered with its text, update and send changed or posted it, although the API has no direct messages (`workspace/direct-messages-scope.md`). `ws_api_scheduled_message_mine_or_404()` now answers 404 for them through `ws_api_scheduled_message_channel_hidden()`; a channel that is gone still lets a failed message be deleted.
- A dry run of the scheduled-message delete answered deleted for a row the run had claimed, while the real call is refused with 422 "It is being posted right now.": `running_at` is now checked before `api_dry_run_stop()`.

## What read clean?
- Discussion start, join, leave, follow: every refusal is said before the rehearsal stops; the existing discussion answers 200.
- Scheduled create and update: omitted fields stay absent (the router drops them), `parent_id` null keeps the reply, '' or 0 clears it; send finds the posted message by id after the posting.
- Note versions: `saved_at` parses the list's `d.m.Y H:i` in the same zone it was written in.

## What was left?
- `GET /workspace/channels/{id}/threads` always answers `has_more` false and has no cursor: a channel with more discussions than `limit` cannot be paged. Paging is a feature, not part of this hunt.
