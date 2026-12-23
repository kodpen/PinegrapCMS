---
name: task-fields-on-cards
description: Plan (owner 2026-12-23): a channel's task fields show on every card and row of a task as badges, no limit of two, 50 fields a channel; steps TC1-TC7; details in its -steps and -look files
priority: 8
---

## Why?
- Owner (2026-12-23, agent channel message 6411, with a picture): the fields show on the task and not on the card, a limit on how many a card shows makes no sense, and the board was promised to be like Trello's.
- Seen on a sandbox that day by the architect and by the critic (message 6421): only the channel's own Board draws them, as one faint line that cuts a field's name. My Tasks' Board, every list row and the task card message draw nothing, yet the window "Task fields" opened from a task on My Tasks offers "On the card".
- Why it never finished: every earlier step was tried on the channel's Board tab only. None walked the owner's path: My Tasks > Board > open a task > "Fields" > "Edit fields" > "On the card" > look at the card.

## What is decided?
- `workflow/decisions-made-workspace-91.md`: every field marked "On the card" shows, with no limit, wherever the task is drawn as a card or a row, as badges; a channel keeps up to 50 fields.
- No schema change: "On the card" stays the key `card` of a field's options, the values stay in `ws_tasks.fields`. A step that seems to need a table or a column stops and asks.
- The board's share link never shows a field's value (owner 2026-12-06).

## Which steps are there? (claim as `[plan:task-fields-on-cards] TC1 — …`)
A line marked `free` may start; the others wait. Red tests first. What each step changes: `task-fields-on-cards-steps.md`. How each screen is put together: `task-fields-on-cards-look.md`.

- TC1 (M) `free` The limits and the reads: no limit on the card, 50 fields a channel, every read of a task carries its card parts; the window's sentence about two fields goes; API and MCP.
- TC2 (M) after TC1: the badges on a board card, on the channel's Board and My Tasks' Board.
- TC3 (M) after TC2: the badges on list rows and on the task card message.
- TC4 (S) after TC3: what is open behind the window "Task fields" follows a change at once; the owner's path walked on both boards.
- TC5 (M) after TC2: the Board's filters take a field.
- TC6 (M) after TC1: a Trello import keeps custom fields.
- TC7 (M) `free` A board column takes a new task from a line at its foot: title, Enter, the next title. It changes the column's foot only (`workspace_board_channel.js`), described in the look file.

Every step opens its screens on a sandbox and fills the PR's "Screen check". Each corrects the memory file of what it changes. When the last has landed the architect deletes the plan's three files.

## What is not in the plan?
- A field on the shared board page, the Timeline, the Planning Board, the calendar, Today or `/task`: no room, as before.
- A value changed on the card itself; a board sorted or grouped by a field; a filter by a field on My Tasks, whose tasks come from many channels.
- A task with no channel: it has no fields, they are a channel's. Its page shows no "Fields" part, as today, and gets one when the task is moved to a channel.
