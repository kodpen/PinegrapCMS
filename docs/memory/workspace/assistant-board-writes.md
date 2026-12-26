---
name: assistant-board-writes
description: Pinegrap AI proposes a board's columns, its task fields and a Trello board brought in (PP5f): kinds, who may, what a deletion takes, late cards, how an import goes on
---

## Which writes does Pinegrap AI propose on a board?
- Kinds of `ws_change_types()` from `ws_ai_bk_kinds()` (`includes/workspace/ai_board_kinds.php`, joined through `ws_ai_wk_kinds()`), applied by the person who asked:
- `board_column` create (channel_id, name, status, tone, work_limit), update (name, tone, work_limit, or `move` left/right alone), delete.
- `board_statuses` update (id: the channel): the first column of each status, for a board that made no column (their id is 0): `todo`, `todo_tone`, `todo_limit` and so on.
- `board_field` create (channel_id, name, type, choices, on_card; decimals, currency, time only here, as the "Task fields" window), update (name, on_card, the whole choice list, or `move` up/down alone), delete.
- `board_import` create: `message_id` (the message carrying the .json) or `file_id`, name, topic, kind, people, `lists` and `members` by name, archived. Department, colour and icon keep the window's defaults.

## Who may?
- Who manages the channel (`ws_can_manage_channel()`), as on the screen; an archived channel's board too, as there. Not a guest. An import: any member, who becomes the channel's owner.
- The import's file: a message of a channel the person reads, or `ws_library_file()`; measured against `ws_board_import_bytes_max()` before it is read.
- workspace:read and workspace:write (`ws_ai_bk_scopes()`).

## What does the card say before the press?
- A deleted column: the column its tasks go to and how many. A deleted field: how many tasks hold a value. A choice list: the choices that go and the tasks that lose their value (`ws_ai_bk_card()`).
- An import: every list's status, every member's person, and what comes in or stays out. The server writes these (`ws_ai_bk_import_fill()`); `brief`, `heir` and `tasks` are never the model's.

## Which are asked every time?
- A delete, a choice list (tier 3) and an import. The rest may go under a leave. No flow makes one or waits on one.

## When is a card out of date?
- A column or field renamed or moved (`ws_ai_bk_state()`: its name and the ones beside it) or gone; a deleted column whose tasks would go elsewhere; a deleted field with another count of values; an import whose file, or a person given tasks, changed (`brief` holds the counts and the file's hash). A name taken meanwhile is refused as the window refuses it.

## How does a long import end?
- The press makes the channel and writes one batch (`WS_BOARD_IMPORT_SECONDS`). The stage stays with `change.txt`; `ws_ai_bk_import_continue()`, run by the screens' tick and the Workspace job, goes on under the import's lock. No card is written twice. A person who left the team ends it with a line in the channel.
- A second press is refused by the change's own status, a second card of the same board by the channel's name.

## Who reads what?
- A card's values: whoever reads the board's channel; an import's whoever may open its file, a private one's only the person who asked until the channel is there (`ws_ai_bk_sees()`).
- The decision names a column or field only where its readers read the board, in the person's own talk or for a public channel (`ws_change_readers_open()`); an import's never the file, name or people.

## How are the ids found?
- `read_module` kinds `board_parts` (id: a channel, the request's when left out) and `board_file` (id: the message, of_id: a file): the window's preview. A channel closed to the assistant is not read.

## Where is it tested?
- `tests/workspace_ai_board_kinds_test.php`. PR #18448.

Related: assistant-task-rest-writes.md, workspace-board-columns.md, workspace-task-fields.md, workspace-board-import-write.md, workspace-change-moves.md
