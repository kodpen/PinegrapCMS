---
name: workspace-channel-board-today
description: Whose day is "today" on a channel's Board tab (Board, List, Timeline): the reader's, as on My Tasks (ws_channel_board()'s today option); what keeps the site's day; when a Timeline date says its year
---

## Whose day is "today" on a channel's Board tab?
- The reader's, `ws_task_reader_today()`, as on My Tasks: their own time zone when they have one, else the site's (#22563). The actions `ws_channel_board` and `ws_channel_tasks` hand it over as the option `today`; `ws_channel_board_today()` reads it.
- It decides, together: a card's due chip and days late, the due text and rose tone of a List row, the figures "Due this week" and "Overdue" with their filter and their SQL counts, the date columns and the due date a card dropped there gets, the Timeline's line for today, its "Today" button and the current week of its phone list.
- The script asks no clock of the browser: `ctx.today` of `workspace_board_timeline.js` is the `today` of the board's answer.
- Symptom before #22563: a person in Auckland on an Istanbul site saw a task overdue on My Tasks and due today on the Board tab, in the afternoon in Istanbul.

## What keeps the site's day?
- A caller that hands no `today` over: the API (`workspace.channels.board.get`, as every day the API answers, `api/api-meta-language-timezone.md`) and a board's share link, one page for everybody who has it.
- "Finished earlier" on Done (`WS_CHANNEL_BOARD_DONE_DAYS`): a length of time, not a due date, so every reader has the same cards there. "Done in the last 7 days" counts seconds and reads no day.
- What the site does by itself: a rule of the board, a reminder, a repeating task's next copy, "Ran n times this week".

## When does a Timeline date say its year?
- When it is not in the year of the reader's today: the head of a week and the line under a title on a phone, a mark's card and its pill while it moves (`dayText()`, `spanText()` in `workspace_board_timeline.js`, #22562). Before, a week of January read "4 Jan – 10 Jan" in December.
- A span with such a day is written by the browser's `formatRange()`, in the language's own order: a year both days share once ("25 Jan – 7 Feb 2027"), over the turn of the year each its own ("28 Dec 2026 – 3 Jan 2027"), the rule of `pg_list_period_heading()`.
- The wide grid's month heads always say the year ("January 2027").

Tests: `tests/workspace_channel_board_over_limit_test.php` (the same board read with the site's day and with the next one), `tests/workspace_board_timeline_test.php` (the years, in four languages).

Related: docs/memory/workspace/workspace-my-tasks-screen.md, docs/memory/workspace/channel-list-week-end.md, docs/memory/platform/turn-of-the-year-hunt.md
