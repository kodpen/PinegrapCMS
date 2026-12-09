---
name: message-delete-trace-guest
description: The Workspace guest page draws "This message was deleted." as the panel does (#14702): which deleted rows it reads, the bare line, what it never carries
---

## What does a guest see of a deleted message?
- Architect (2026-12-09, issue #14702): the guest page draws the line as the panel does, fixed by PR #14723. Before it the page read only `deleted_at = 0` rows, so a guest's answer hung under nothing.
- `ws_guest_messages()` reads kept rows and rows deleted since `ws_delete_trace_from` (`ws_guest_deleted_sql()`), then keeps a deleted one only when `ws_message_delete_traces_map()` says true (`ws_guest_row_shown()`, pure). Only rooms and shared channels the guest already reads; a guest's own message follows the same rule.
- The row is `deleted: true` with sender, badge and time only: no words, files, reactions, quote or highlights; `drawTrace()` in `workspace_guest.js` draws "This message was deleted." (`deleted`, `.pg-guest-deleted`, italic and muted) with no reaction or reply button. A file of a group whose head is listed goes with the head, as on the panel. Untraced deleted rows still take places in the page's 80.

## Tests?
- `tests/workspace_guest_rooms_test.php` (`ws_guest_row_shown()`, `ws_guest_deleted_sql()`, the bare line).

Related: docs/memory/workspace/message-delete-trace.md, docs/memory/workspace/guest-agent-lines.md
