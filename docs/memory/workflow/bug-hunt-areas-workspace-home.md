---
name: bug-hunt-areas-workspace-home
description: Bug hunt of the Workspace Today page (2026-12-05, #13683): the five faults fixed in home.php and its cards, what was read clean
---

## What was the area?
- The Workspace's first page, Today (`?view=home`): `includes/workspace/home.php` (`ws_home()` and what it gathers) and its cards in `assets/js/workspace.js` (`drawHome()`, `homeWaiting()` … `homeAbout()`). Page described in `workspace/workspace-today-page.md`.
- Tests: `tests/workspace_overview_test.php`, `tests/workspace_today_test.php`.

## What was fixed?
- Today and overdue missed the tasks due today behind a long overdue list or undated tasks stored as 0000-00-00 (one read to today, cut at 200, by due date). Now two reads, `ws_home_due_filters()`.
- Coming up (nothing due) listed 0000-00-00 tasks before the nearest dated ones. Now pressing, dated from 0001-01-01, then any: `ws_home_coming_filters()`.
- Waiting for you's badge counted the five rows of each kind sent, while the greeting's line counted all approvals, read receipts and questions: `waiting_asked` from `ws_home()`.
- A reply or mention in a discussion was named by the discussion's title as a channel, with no lock of its private channel: `ws_home_talk_channel()` names the channel it is in.
- Calendar · today listed an item over at midnight (22:00 to 00:00 yesterday) as 00:00 to 00:00: `ws_home_calendar_rows()` drops what ends by today's start.

## What read clean?
- The greeting and count line, the date label, the digest of unread channels, the joinable channels and Join, Latest decisions, the task tick-off and the reload race (`homeSerial`), the access gates of each list (`ws_can_read_channel()`, direct messages left out).
- Left as they are: the calendar badge counts the eight rows shown; the lead counts approvals up to 50, receipts and questions up to 20 (the readers' own limits).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-today-page.md
