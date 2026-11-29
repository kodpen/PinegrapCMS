---
name: workspace-notification-places
description: Plan (owner 2026-11-29, message 15984): the Workspace list's "Notifications" row leaves, a notification is counted on its channel's row, the menu's count is their sum; NP1 to NP4
priority: 6
---

## What is asked?
- Owner (2026-11-29, message 15984): the list's "Notifications" row is the Inbox he removed on 2026-11-03 come back, and the count stands on that row instead of the channel the notification is in. Decided: `workflow/decisions-made-workspace-53.md`.
- So the row leaves; a channel's row counts every unread notification the reader has in that channel; the main menu's Workspace count is the sum of the counts the list draws; the bell stays the one list of notifications (`ui/notifications-one-inbox.md`).
- Drawn: `workspace/workspace-notification-places-drawing.md`, boards N1 to N4. Each step's detail: `workspace-notification-places-steps.md` (NP1), `-steps-2.md` (NP2), `-steps-3.md` (NP3), `-steps-4.md` (NP3, NP4). Where a board and those words differ the drawing wins; what neither says is asked of the architect.

## Which rule holds after it?
- A number the list or the menu shows has a row that explains it, and it goes when that row's place is opened and read. No count without a place; no place whose opening leaves its count.
- A notification of a channel is a `ws_inbox` line with `channel_id` above zero. A discussion's line counts on the discussion's row when the reader's "My discussions" lists it, else on its parent channel's row.
- A line with no channel (a task, a note, a meeting, a plan, a flow or a table with no channel) and a line of a mailbox room is counted on no row and not in the menu's count: the bell lists it and the bell's own count carries it.
- The owner was asked whether the tool cells should count those too (poll 272, message 15996). "Yes" adds a step before NP4, written by the architect; until then the rule above holds and no step waits.

## What must it never do?
- Bring back a row, a screen or a list of notifications in the Workspace. `?view=home&inbox=1` keeps opening the bell.
- Change the bell: its rows, its Team chip and its counts stay. `ws_inbox_unread_count()` keeps counting every line, for the bell's side, for Today and for the API's `inbox_unread`.
- Change My Tasks' due count, the E-mails cell's count or any other tool cell.
- Run a list query in the menu on a page that is not a Workspace screen (`tests/workspace_side_test.php`): the menu's count there is one bounded query.
- Change the schema: `ws_inbox` has every column this needs.

## Which steps? (tests red first)
- NP1 (S) the counts by place on the server: `notices` on each channel and discussion row and their sum, beside today's `mentions` and `inbox`. Nothing on a screen changes.
- NP2 (S) after NP1: opening a channel reads every notification of it, for a member or not; "Mark all as read" takes the channels that hold one.
- NP3 (M) after NP2: the list. The "Notifications" row leaves, the accent count is `notices`, a folded place carries its rows' sum, the Unread filter keeps such rows, the menu's count is the sum. Opened on a sandbox with the Workspace on.
- NP4 (S) close-out after NP3: the lasting facts to `workspace/` and `ui/`; this file and its four files deleted.
- One worker at a time: a step waits for the landing of the one before it.

## What is not covered?
- The bell's delete that leaves the Workspace line unread: issue #12514, its own PR. Both touch `ui/notifications-one-inbox.md`; the later PR keeps the other's text.
- Where the reader lands inside a channel that holds a reminder of an old message: as today.
- A count for the lines with no channel: the owner's answer to poll 272.

Related: docs/memory/workspace/workspace-notification-places-drawing.md, docs/memory/workspace/workspace-menu-list.md, docs/memory/ui/notifications-one-inbox.md
