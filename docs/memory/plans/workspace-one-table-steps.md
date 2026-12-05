---
name: workspace-one-table-steps
description: Steps OT1 to OT4 of plan workspace-one-table: the table card's column, actions and read, the card in the conversation, the "Add a table" window, the paperclip holding files only
---

## Where is the plan?
- `workspace-one-table.md`. Its holder, the architect, marks lines `free`. The drawing: `workspace/channel-table-card-drawing.md`.

## Which steps?
- OT1 (M, `free`) The card's store and read. No screen.
  - Migration: `ws_wtables.card_message_id` INT UNSIGNED NOT NULL DEFAULT 0, the message that carries the table's card.
  - Action `ws_wtable_channel_new` (channel, name, starter, samples): makes the channel's table, posts the card's message as the person, writes the column; refusals as the Data list's "New table" gives them.
  - Action `ws_wtable_card_post` for a channel's table that has no card (the drawing's last section): posts one and moves the column to it.
  - The conversation's payload gives `table_card` for such a message: name, link, column names, the first three rows as shown text, row count, changed by and when, `can_write`, `state` (live, binned, gone). The API's message gets the same field (`check_api_schema.php`).
  - A deleted message clears the column; the table stays.
  - Test: the card map for a reader, a writer and a stranger; binned and gone; the two actions' refusals.

- OT2 (M, `free`) The card in the conversation: board T2. After OT1.
  - A source file of its own in the workspace bundle (`workspace_table_card.js`), called from `workspace.js` as the note card is; the look's plain card.
  - "Download as Excel" is today's export (`workspace/workflow-tables-export.md`); "New row" opens the table's row drawer.
  - Screen check: a filled, an empty, a binned table; six columns; a phone.

- OT3 (M, `free`) The "Add a table" window: board T1. After OT2.
  - Insert's "Table" opens the window; its three choices end in OT1's action, today's size picker and today's `newOfficeFile('xlsx')`.
  - Screen check: each choice, a refusal, a direct message, a phone.

- OT4 (S, `free`) The paperclip holds files only: board T3. After OT3 and after DN2 of plan `workspace-document-note`, so nothing leaves before its new door stands.
  - "Show in the channel" in a channel table's "⋯" menu on its screen.
  - Closes the plan: what lasts goes into `workspace/workflow-table-channel.md`, `workspace/workspace-channel-composer.md` and `platform/office-new-files.md`; the `[NEW]` line in its body; the drawing file stays, this file is deleted.

Related: docs/memory/plans/workspace-one-table.md, docs/memory/workspace/channel-table-card-drawing.md, docs/memory/workspace/workflow-table-channel.md
