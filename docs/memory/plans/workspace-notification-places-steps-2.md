---
name: workspace-notification-places-steps-2
description: Plan workspace-notification-places, NP2: the reading rule: a channel's opening reads every notification line of it, for a member or not; "Mark all as read"; the writers checked; tests
---

## Where is the plan?
- `workspace-notification-places.md`; NP1 is in `workspace-notification-places-steps.md`. Files are under `includes/workspace/`.

## NP2: what reads a line?
- `ws_channel_notices_read($channel_id, $user_id, $message_id)`: marks read every unread line of the reader with that `channel_id` and (`message_id = 0` or `message_id <= $message_id`), whatever its kind; `ws_bell_sync_read()` when a row changed. The message id is written as a bare integer, as in `ws_channel_mark_read()`.
- `ws_channel_mark_read()` calls it in place of its own kind list (`mention`, `agent_answer`, `mail_customer`, `guest_message`).
- A reader who is no member: `actions.php` 2298 (the channel's page) and 2424 (the sync with `read`) call `ws_channel_notices_read()` alone when there is no membership row; `api_resources.php` 3021 is checked for the same.
- `ws_read_all()` and its pure `ws_read_all_marks()` (`channels.php`) also take every channel the list draws in which the reader holds an unread line: joined with nothing past the mark, or not joined. Each goes through `ws_can_read_channel()` and is read up to its newest message.
- Kept: an acknowledgement reads its reminder, a hidden message its lines, a task and a note their own lines.

## NP2: where does it break, and which test?
- A writer that gives a line a `channel_id` and the id of a message in another channel leaves the line unread until that channel passes the id: the step reads every `ws_notify()` call that gives both and corrects one that does so (a discussion's line carries the discussion's id and a message of the discussion).
- A reminder of an old message (`ack_reminder`, `approval_reminder`) is read by the channel's opening. Architect (2026-11-29): a notification is done once the reader has opened its place; the thing asked for stays open on its message.
- Red first: the condition builder in `tests/workspace_channel_read_test.php` (no kind in it, the message bound, integers); `tests/workspace_read_all_test.php` (a channel with a line and no unread message, a channel not joined, a mailbox room left out).
- Memory in the same PR: `ui/notifications-one-inbox.md` (what reads a line), `workspace/workspace-menu-unread.md` ("Mark all as read").

Related: docs/memory/plans/workspace-notification-places.md, docs/memory/plans/workspace-notification-places-steps-3.md
