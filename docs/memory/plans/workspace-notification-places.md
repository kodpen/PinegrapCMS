---
name: workspace-notification-places
description: Plan (owner 2026-11-29): the Workspace list's "Notifications" row leaves, a notification is counted on its channel's row or its tool's cell, the menu's count is their sum; NP1 to NP6
priority: 6
---

## What is asked?
- Owner (2026-11-29, message 15984): the list's "Notifications" row is the Inbox he removed on 2026-11-03 come back, and the count stands on it instead of the place the notification is in. Owner (poll 272): the tool cells count theirs too. Decided: `workflow/decisions-made-workspace-53.md`.
- So the row leaves; a channel's row counts the reader's unread notifications in it, a tool's cell those of its records; the menu's Workspace count is the sum the list draws; the bell stays the one list (`ui/notifications-one-inbox.md`).
- Drawn: `workspace/workspace-notification-places-drawing.md`, boards N1 to N6. Each step's detail: `workspace-notification-places-steps.md` (NP1), `-steps-2.md` (NP2), `-steps-3.md` and `-steps-4.md` (NP3, NP6), `-steps-5.md` and `-steps-6.md` (NP4), `-steps-7.md` (NP5). Where a board and those words differ the drawing wins; what neither says is asked of the architect.

## Which rule holds after it?
- A number the list or the menu shows has a place that explains it and goes when that place is opened. No count without a place; no place whose opening leaves its count.
- A notification of a channel is a `ws_inbox` line with `channel_id` above zero. A discussion's line counts on the discussion's row; one "My discussions" does not list gets a row of its own while the line stands (`workspace/workspace-notice-places.md`).
- A line with no channel counts on the cell of the tool whose screen it opens (My Tasks, My Notes, Data, Flows, Work Calendar, My calendar) while the reader's list draws that cell. It falls when its record is opened; a line that names no record, when its tool's screen is opened.
- An e-mail's line and a scheduled message's have no place in the list: the bell alone, and not in the menu's count.
- Accent in the list means a notification. A place's own count (unread messages, tasks due) is quiet.

## What must it never do?
- Bring back a row, a screen or a list of notifications in the Workspace. `?view=home&inbox=1` keeps opening the bell.
- Change the bell: `ws_inbox_unread_count()` keeps counting every line, for the bell, for Today and for the API's `inbox_unread`.
- Drop My Tasks' due count (owner 2026-11-22): it stays the cell's own count, drawn quiet, while the cell holds no notification.
- Run a list query in the menu on a page that is not a Workspace screen (`tests/workspace_side_test.php`): the menu's count there is one bounded query.
- Change the schema: `ws_inbox` has every column this needs.

## Which steps? (tests red first; each waits for the one before it)
- NP1 (S) the counts by place on the server: `notices` on each channel and discussion row and their sum. Nothing on a screen changes.
- NP2 (S) after NP1: opening a channel reads every notification of it, for a member or not; "Mark all as read" takes the channels that hold one.
- NP3 (M) after NP2: the list. The "Notifications" row leaves, the accent count is `notices`, a folded place carries its rows' sum, the menu's count is the sum. Opened on a sandbox.
- NP4 (M) after NP3: the tool cells count their notifications, and what reads them. Opened on a sandbox.
- NP5 (M) after NP4: My Tasks' group "With a notification" and the dot on a task's and a flow's row. Opened on a sandbox.
- NP6 (S) close-out after NP5: the lasting facts to `workspace/` and `ui/`; this file and its seven files deleted.

## What is not covered?
- The bell's delete that leaves the Workspace line unread: issue #12514, its own PR. Both touch `ui/notifications-one-inbox.md`; the later PR keeps the other's text.
- A count on a place behind "More" (Scheduled messages).

Related: docs/memory/workspace/workspace-notification-places-drawing.md, docs/memory/workspace/workspace-menu-list.md, docs/memory/ui/notifications-one-inbox.md
