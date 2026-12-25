---
name: workspace-change-readers
description: Who reads a change card's values: ws_change_sees() asks the kind's right, else the gate of its record; a kind with neither is closed; where a new kind is entered
---

## Who reads the values on a change's card?
- `ws_change_sees()` (`includes/workspace/change_names.php`). A kind with a right: whoever holds it; a submitted form (`form`, `record_new`) also asks the edit right of its form's folder (PR #20663). A kind without one: whoever may open the record the change is on, and always the person who asked. The others see the card with its kind and its state, without the name and the values.

## Which gate does a kind without a right ask?
- A booking: `ws_change_allowed()`. An e-mail conversation: `ws_ai_mk_sees()`. A task's note and a time entry: `ws_ai_tk_sees()`. A board's kinds: `ws_ai_bk_sees()`.
- The kinds of `ws_change_record_gated()` (a note, where it is kept, a group of notes, a table's row, a flow, a message's file, a deleted task, a short link, a glossary term): `ws_change_reader_record()`, the same gate that lets a card name the record (`ws_change_reader_name()`).
- The kinds of `ws_change_place_gated()`: `ws_change_place_reached()`. An e-mail answer follows its conversation; a channel, a channel's file, note, memory and Word file that channel; a task and what is on it that task; a page, its text, its publishing, a new page or form, a file, a folder, a translation and a comment the edit right of the folder; a menu item its menu; a plan item the team, as on the calendar.
- A record not made yet: the person who asked, and whoever reaches the place its fields name (the table of a row, the channel of a task, the menu of a menu item) or, for one that lies in a folder, may edit that folder, as of the record once made: `ws_change_folders_of()`, a new page's being the drafts and the folder it names. A short link and a glossary term: whoever may make one. A new task that names no channel: the person who asked.
- The kinds of `ws_change_channel_read()` (a copy of a channel's note, a review date, a reviewed translation, a redirect, a site setting, the person's own status and quiet hours): whoever reads the card's channel.

## What does a new kind need?
- A right in `ws_change_types()`, or a line in one of these functions. A kind with neither is closed: only the person who asked reads it. `tests/workspace_change_readers_test.php` holds the lists against every kind the code knows.

Related: workspace-change-names.md, workspace-record-kinds.md, workspace-change-proposal-display.md
