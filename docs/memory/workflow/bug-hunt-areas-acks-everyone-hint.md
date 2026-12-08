---
name: bug-hunt-areas-acks-everyone-hint
description: Bug hunt of read receipts and the @herkes hint of a discussion (2026-12-08): a take back reads its reminders; the hint leaves out agents woken by name
---

## What was read?
- `includes/workspace/acks.php`: who may ask (`ws_ack_can_request()`), who is counted (`ws_ack_counted_ids()`: channel members now, in the team, the writer left out), the Read it answer, who sees the list, the day-old reminder, the waiting list of the overview.
- `assets/js/workspace_acks.js`: the button, the count, the Who has read it drawer, the pinned bar, the Today rows.
- `includes/workspace/everyone_hint.php`: the line under a discussion's `@herkes` that woke nobody, the one-go list of the channel's agents in the people panel, the add of several; `agents.php` / `messages.php` read for the callers only.

## What was fixed?
- Stop asking for read receipts left every reminded person's "asks for your read receipt" line unread, in the Workspace inbox and the bell, leading to a message with no Read it button any more. `ws_ack_request()` off now marks the message's `ack_reminder` lines read and syncs each bell (`ws_bell_sync_read()`). Test: `tests/workspace_acks_test.php`.
- `@herkes @coder` in a discussion: coder woke by its name, yet the line said the tag woke no agent and listed coder among the agents to name. `ws_everyone_hint_by_name($rows, $woken)` leaves out the agents the message woke; none left, no line (`workspace/workspace-everyone-mention.md`). Test: `tests/workspace_everyone_hint_test.php`.

## What was read clean?
- Guests: never counted (`guest_id` in `ws_acks_map()`), never list; the guest room calls none of the ack actions.
- Joins and leaves: the count is read live per membership generation; a leaver drops out, a joiner comes in, the reminder goes to the counted people of the moment.
- The list: writer, asker and staff only, after the channel's read check in `actions.php`; the API's readers route uses the same map.
- The one-go list offers only the channel's active allowed agents not yet the discussion's own; the add of several dedupes ids and names each refusal.

## What was left, and why?
- A deleted message keeps its unread reminder lines: the delete is in `messages.php`, held by an open PR at the time; small, no issue opened.
- `ack_can_request` of `ws_message_payload()` (messages.php) skips the past-version test `ws_ack_can_request()` makes; the server refuses the ask, so the menu entry only fails with a message. Same held file.
