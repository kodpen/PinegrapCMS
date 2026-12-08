---
name: api-inbox-direct-reach
description: The API inbox's read mark and unread counts per caller: a key or an OAuth connection neither marks nor counts a direct message's lines; the person's own team devices session does both (#14479)
---

## What does POST /workspace/inbox/read mark, per caller?
- The person's own team devices session (`POST /auth/login`): every unread line it names, or all of them with `all: true`.
- An application key or an OAuth connection: the same, but a line about a direct message (`ws_channels.kind = 'direct'`) is skipped, with ids and with `all: true`; `updated` counts only the lines marked.
- The rule is `ws_direct_api_reach()` after `ws_api_direct_reads_open()`, as for the list, `changed_since` and `/{id}` (`ws_api_direct_inbox_rows()`, `api/api-workspace-directs.md`).

## What do the unread counts cover?
- `unread` in the answer of `POST /workspace/inbox/read` and `inbox_unread` in `GET /workspace/sync` both come from `ws_api_inbox_unread()`: every unread line for the person's own session, the lines about no direct message for a key or a connection.
- The panel's bell, Today and the Workspace count still use `ws_inbox_unread_count()`, which counts every line.

## How is it built?
- `ws_api_inbox_reach_where($reach)` (pure, `includes/workspace/api_inbox.php`): '' when reached, else an `AND NOT EXISTS` on a direct `ws_channels` row for the line's channel. For a key or a connection the mark first reads the matching ids, then hands them to `ws_inbox_mark_read()`.

## Why, and what did it fix?
- #14470: an app signed in through an OAuth connection called the mark with `all: true` and the person's direct-message lines left the bell and the Workspace count unseen; a key or a connection also showed a count it could never open. `ws_api_person_only()` alone passes an OAuth connection (a device row).

Tests: `tests/workspace_api_inbox_reach_test.php`.
