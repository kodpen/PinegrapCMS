---
name: bug-hunt-areas-api-inbox
description: Bug hunt of the Workspace inbox in the external API (GET /workspace/inbox, its line, POST /workspace/inbox/read, 2026-12-05): what was fixed for Claude's application, what read clean, what was left
---

## Which area and files?
- `includes/workspace/api_inbox.php` and its tests in `tests/workspace_api_test.php`. Hunted in PR #13680 `[iş] Bug hunt: Workspace inbox API`.

## What was fixed?
- Claude's application never heard that a line about a purged discussion was gone: the purge deletes the channel row with the lines, and the Claude check of a deletion mark looked the channel up and found none. A line taken away (a mark, or a row out of reach) about a channel that is no more is now heard of; it carries only id and kind (`ws_api_inbox_claude_hears()`).
- Claude's application was given a scheduled action's name and words from a channel it may not be asked in, once the person could no longer read that channel: the check went by the line's place, which is 0 then. It now goes by the action's channel (`ws_api_inbox_claude_channel_id()`).

## What read clean?
- The list's cursor (follows rows read, short pages with a cursor), unread and note_id filters, the 404 of a line out of reach, the changed lines' stamps (every writer of `ws_inbox` moves `created_at` or `read_at`), the merge of live lines and deletion marks by id, reload, `inbox_changed_at`, POST /workspace/inbox/read (person only, dry run, skipped ids, bell marked with it), the plan reminder's hidden words.

## What was left?
- With many changed lines in channels Claude may not hear of, the changed lines' walk stops after 20 reads and gives a short page that reads as the end (#13684): the fix needs a field beside `list` or another bound, a choice for the architect.
