---
name: workspace-change-readers
description: Who reads a change card's values: ws_change_sees() asks the kind's right, else the gate of its record; a kind with neither is closed; where a new kind is entered
---

## Who reads the values on a change's card?
- `ws_change_sees()` (`includes/workspace/change_names.php`). A kind with a right: whoever holds it. A kind without one: whoever may open the record the change is on, and always the person who asked. The others see the card with its kind and its state, without the name and the values.

## Which gate does a kind without a right ask?
- A booking: `ws_change_allowed()`. An e-mail conversation: `ws_ai_mk_sees()`. A task's note and a time entry: `ws_ai_tk_sees()`. A board's kinds: `ws_ai_bk_sees()`.
- The kinds of `ws_change_record_gated()` (a note, where it is kept, a group of notes, a table's row, a flow, a message's file, a plan item, a deleted task, a menu item, a short link, a folder, a glossary term): `ws_change_reader_record()`, the same gate that lets a card name the record (`ws_change_reader_name()`).
- A record not made yet: the person who asked; a new table row also whoever reaches the table, a new menu item, short link, folder or glossary term whoever may make one.
- The kinds of `ws_change_channel_read()` are read by whoever reads the card's channel.

## What does a new kind need?
- A right in `ws_change_types()`, or a line in one of these functions. A kind with neither is closed: only the person who asked reads it. `tests/workspace_change_readers_test.php` holds the lists against every kind the code knows.

Related: workspace-change-names.md, workspace-record-kinds.md, workspace-change-proposal-display.md
