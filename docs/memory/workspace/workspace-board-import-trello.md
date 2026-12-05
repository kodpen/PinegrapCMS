---
name: workspace-board-import-trello
description: A Trello board's JSON export read as a new channel's board (BD6 first part): the reader, the stage, the preview's answer, limits, what maps to what, what is left out
---

## What does the first part of BD6 do?
- Reads one Trello board export and answers the preview; it writes nothing to the workspace. The window in the New channel window and the batches are the second part (`plans/workspace-board-depth-import.md`).
- Endpoint `workspace_board_import.php`: `upload` (multipart, `files[]`, one `.json`) stages and answers the preview; `preview` (JSON, `stage`) answers it again; `discard` drops the stage. Token checked as the notes import does; any workspace member (who may make a channel) may use it.

## How is the file read?
- `ws_board_import_trello_read($text, $tone_names, $zone)`, pure. A file without `lists`, `cards` and `name` is `not_trello`. Field names as known in 2026-12 (Trello's pages could not be opened): lay a real export against the fixture `tests/fixtures/trello/board.json` when one is at hand.
- Lists: open ones by `pos`; the status guessed by `ws_board_import_status_guess()`: a name holding a done word (done, completed, bitti, tamamlandı …) is `done`, the first list or a to-do word `todo`, the rest `doing`. Archived lists and their cards are left out.
- Labels: one a name, case not counted (the second "urgent" folds into the first); a nameless label takes its tone's name, so two greens are one label. Tone by `ws_board_import_trello_tone()`: yellow amber, red and pink rose, purple violet, sky teal, lime green, black and none gray; `_dark`/`_light` shades take their colour.
- Cards: title (255), description through `ws_note_import_convert()`, checklists after it (`**Name**` then `- [x]`/`- [ ]` items), attachments as `- File: [name](url)` (a non-http address as words), cut at 8000. Start and due become days on the site's clock; a start after the due day is dropped. Archived cards are kept with `archived` true for the preview's switch. `<@user:12>` text is untagged.
- Comments: `commentCard` actions, oldest first, with the writer's name (from the members when the action has none) and time.

## Which limits hold?
- 20 MB (`WS_BOARD_IMPORT_BYTES_MAX`, or the server's upload limit when less), 2000 cards counted with archived ones (`WS_BOARD_IMPORT_CARDS_MAX`), 12 open lists (`WS_BOARD_IMPORT_LISTS_MAX` = `WS_CHANNEL_STAGES_MAX`; more refused with the count), 30 labels (the channel limit; the rest left out with a warning), 10 labels a card.

## What does the preview answer?
- `ws_board_import_preview()`: name, topic, counts and `summary` ("6 lists, 84 cards, 9 labels, 5 people"), `lists` (key, name, status, cards), `statuses` (all but Cancelled), `members` (key, name, username, the person offered, cards), `people` (whom the importer may give tasks to, `ws_can_assign_to()`), `labels`, `archived`, `warnings` (sentences: archived lists, covers, custom fields, stickers, votes …).
- A member is matched by `ws_board_import_member_guess()`: one team member of that name (Turkish letters folded), else one of that username, else nobody.

## Where is the stage?
- `data/temp/ws_board_import_<token>/stage.json` (user, created, file, board); the token kept in `$_SESSION['software']['ws_board_import']`, one a session; swept after a day. Write and folder helpers are the notes import's (`ws_note_import_replace()`, `ws_note_import_temp_dir()`).

## What is left for the second part?
- The import window (three states, `workspace-board-depth-drawing.md` board G), the `import` step in batches (channel, columns from the lists and their statuses, labels, tasks by `ws_task_create()`, comments, members' assignments), `finish`, and the summary line. A Cancelled column for archived cards counts against the 12 columns: settle it there.

Related: docs/memory/plans/workspace-board-depth-import.md, docs/memory/workspace/workspace-notes-import.md, docs/memory/workspace/workspace-board-columns.md, docs/memory/workspace/workspace-task-labels.md
