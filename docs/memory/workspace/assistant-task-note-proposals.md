---
name: assistant-task-note-proposals
description: What an assistant proposes when asked on a task or in a note: tasks, bulk changes, scheduled actions, flows; where the cards stand, who may press, the line in the note, the card "Permission needed"
---

## What can be proposed there?
- What a talk takes: a new task, a change, one change for many records, a scheduled action, a flow, a note on another task; by Pinegrap AI and by Claude (#20514). What a task draws: `assistant-task-made-cards.md`. Still owed: a page's content or design, and in a note what is drawn (`assistant-windows-list.md`).
- What is drawn for a note would stand in the same talk: `ws_ai_made_window()` answers nothing for a note, and `ws_ai_note_answer()` writes the talk's line only for a proposal or a permission; both have to open first.
- A proposed task is a new record of the kind `task`, never a `ws_ai_drafts` row: that one stands only under a message. Claude's `tasks` are turned into such changes (`ws_ai_drafts_as_changes()`).
- An application (`workspace.tasks.changes.propose`) still proposes neither a flow nor a bulk change on a task.

## Where does a proposal asked for on a task stand?
- On the task, under the run that made it (`ws_ai_changes.task_id`, channel 0). The drawer draws the channel's own cards: `changeCards()` in `workspace.js` lends `changesNode()` to `workspace_task_delegate.js`; there is no second card.
- Whoever may see the task reads the card; only the person who asked gets Apply, with their own right on the record. `ws_change_place_open()` is the one question "may this person decide it where it stands": opening a flow draft, its picture and Undo ask it.
- A new task and a new flow go to the task's channel, where the asker and the assistant may read it (`ws_ai_request_channel_id()`).
- Undo works there too and leaves no decision in a channel.

## Where does a proposal asked for in a note stand?
- In the asker's own talk with that assistant, under the line "Asked in the note ...". The note stays text and its answer ends with one link line that names whose talk it is, because a note is read and printed by people who may not do what a card does. The link opens nothing of the talk for anybody else.
- The request's `reply_message_id` is that line of the talk. The note's line is made as the answer is written into the note (`ws_ai_note_line()`), and a full note shortens the words, never the link.
- `ws_ai_note_answer()` closes the request for both assistants, under a lock: the talk's line first, then the note's words.
- A person who may not use the assistants has no talk: nothing is proposed from their note (`ws_ai_request_proposes()`). A note locked meanwhile is not named.
- One bell line: the note's. The talk rings none of its own.

## What about a missing permission?
- `ws_ai_permission_origin()` answers `task` and `note`. On a task the card stands under the run, for whoever may see the task; a note's stands in the talk, also when the request was given up.
- Given, the request is asked again: a run on the task by the run's own checks, a note's while the asker may still write in it. The note's answer is written by the screen that has the note open, and the card says so.

## Which fault was met on the way?
- An embedded flow drawing threw a script error once it was closed: its watcher of the tool strip reported after the drawing was gone (`stripWatch()` in `workspace_flow.js`).

Tests: `tests/assistant_task_note_test.php`, `assistant_windows_test.php`, `assistant_permission_card_test.php`.

Related: assistant-windows-list.md, assistant-permission-card.md, agent-tasks.md, ../plans/assistant-windows-same-tools.md
