---
name: undo-new-task-note-event
description: Undo of a new task, note or calendar event an assistant or the Site keeper made at once (change_made_undo.php), who worked on it since; the keeper's events on a calendar visitors see
---

## Why had they no Undo?
- A task's channel and an event's calendars stand in a new record alone, which makes the change tier 3, so `ws_agent_undo_reverse()` gave null; a note has no `delete` in the catalogue. A new task of no channel did offer Undo, and `ws_task_delete_check()` refused it to everybody but its maker, an administrator too: "Undo this run" then said that one could not be undone.
- The tier is not changed: it also says what an agent applies at once.

## Where do they go?
- A task to the Recycle Bin (`ws_task_delete()` with `$undo`, which leaves out the rule of the maker and the channel's manager; a restore still asks it). A note and an event have no bin and are deleted for good.
- The Undo of a note or an event asks first and says so (`ws_made_undo_asks()`, `undo_asks` of the change): on the work card, the change card and in the Assistant column. The question of "Undo this run" says it too.

## Who may press?
- Whoever may undo the run's other changes (`ws_agent_change_undo_check()`: posts in the channel, may change the record), for 7 days. A person's own note stays theirs alone.

## When is it refused?
- When somebody worked on it since: "Not undone: <names> worked on this since." (`ws_made_undo_signs()`, `ws_made_undo_others()`). Of a task: a note, time, a checklist line, a person put on it, a link, a step, an answer under its card, its closing, a hand-over to an assistant, a repeat. Of a note: its last writer, a share. Of an event: its last writer.
- The maker's own signs count only from 10 seconds after the run's last write on it (`WS_AGENT_UNDO_WRITE_SECONDS`); the Site keeper's never.
- An event with a reserved place says that somebody has reserved one.
- An edited field of a task (its title, date, channel) keeps no name, so "The record changed after this change, so it cannot be undone." is said.

## Why does a step of a chain card offer none?
- A person presses each step, and what a person applied has no Undo of this kind (`ws_agent_undo_open()`). The record is deleted on its own screen.

## Where does the Site keeper make them?
- Its new note, and its new task that names no channel, stand in the channel it reports to (`ws_keeper_room()`). Before, the note belonged to the keeper alone: nobody could open it. The keeper still reads no channel.
- The step "Permission" says it in two lines, "In the Workspace" (`ws_keeper_room_said()`), for a duty whose area "Workspace" proposes or applies.

## Which event of the keeper waits for a person?
- Architect (2026-12-28): a new event on a calendar visitors see waits whatever right the duty holds; the right to publish was given for articles.
- `ws_keeper_event_held()`, code `calendar` of `ws_keeper_held_more()`. Seen by visitors: a page or widget shows the calendar (`pg_calendar_view_pages()`) and its folder is not private. An update that publishes an event there waits as well, or the rule is passed in two steps.

## Whose row had no name?
- A note written at once: its item on the work card keeps no title, so the row was blank. It takes the change's own label (`ws_assist_card_row()`).

## Tried?
- On a sandbox (confirmed 1, 2026-12-28), a keeper that changes by itself: each kind undone alone and by "Undo this run", refused after a note, a time row, a tick, a closing and an edit; a new event of the Main Calendar waited and was put on by a person. No model was asked.

Tests: `tests/workspace_made_undo_test.php`.

Related: docs/memory/workspace/agent-risk-tiers.md, docs/memory/workspace/workspace-undo-made-record.md, docs/memory/workspace/task-bin.md, docs/memory/workspace/keeper-permission-step.md
