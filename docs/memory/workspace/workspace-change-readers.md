---
name: workspace-change-readers
description: Who reads a change card's values, also of a bulk change and of a job's rows: the kind's right and the gate of its record, by the function the decision asks; a kind with neither is closed
---

## Who reads the values on a change's card?
- `ws_change_sees()` (`includes/workspace/change_names.php`). A kind with a right: whoever holds it; one of `ws_change_right_narrowed()` also asks its record, below. A kind without one: whoever may open the record the change is on, and always the person who asked. The others see its kind and its state: no name (`ws_change_name_held()`), value, reason or words of a refusal.
- The rule is `channel-readers-open-record.md`'s: the card and the decision ask one function, `ws_change_people_open()` (`change_open.php`), of one reader or of all.

## Which kinds ask their record beside their right?
- `ws_change_right_narrowed()`: a submitted form (`form`, `record_new`) the edit right of its form's folder; a calendar event one of the reader's calendars, a new one the calendars it names; a record's review date as a page's, below. Managers: all.

## Who reads the card of a bulk change?
- `ws_change_sees_many()`: the kind's right; for pages, files and events every record it reaches (`ws_bulk_reached()`: applied, those it was on; waiting, those it would reach now; and those its rows name), in as many queries for 1,000 records as for 1. Else the kind and the number alone.
- E-mail conversations, tasks and plan items: the rows the reader sees (`ws_ai_mk_sample_for()`, `ws_bulk_work_rows_for()`).

## Who reads the rows of a job's card?
- `ws_assist_card_closed()`: a page, file, comment, submitted form, event or not-found address the reader could not open is "A record", without its question, answer and note. The person it runs for reads all.

## Which gate does a kind without a right ask?
- A booking: `ws_change_allowed()`. An e-mail conversation: `ws_ai_mk_sees()`. A task's note and a time entry: `ws_ai_tk_sees()`. A board's kinds: `ws_ai_bk_sees()`.
- The kinds of `ws_change_record_gated()` (a note, where it is kept, a group of notes, a table's row, a flow, a message's file, a deleted task, a short link, a glossary term): `ws_change_reader_record()`, the same gate that lets a card name the record (`ws_change_reader_name()`).
- The kinds of `ws_change_place_gated()`: `ws_change_place_reached()`. An e-mail answer follows its conversation; a channel, a channel's file, note, memory and Word file that channel; a task and what is on it that task; a page, its text, its publishing, a new page or form, a file, a folder, a translation and a comment the edit right of the folder; a menu item its menu; a plan item the team, as on the calendar.
- Also there: a redirect and a translation update: the managers, whose screens they are. A review date: the managers, and the user role on an item that is theirs and that they may edit, as on Content review.
- A record not made yet: the person who asked, and whoever reaches the place its fields name (the table of a row, the channel of a task, the menu of a menu item) or, for one that lies in a folder, may edit that folder, as of the record once made: `ws_change_folders_of()`, a new page's being the drafts and the folder it names. A short link and a glossary term: whoever may make one. A new task that names no channel: the person who asked.
- The kinds of `ws_change_channel_read()` (a copy of a channel's note, a site setting, the person's own status and quiet hours): whoever reads the card's channel.

## What does a new kind need?
- A right in `ws_change_types()`, or a line in one of these functions; a right that is narrowed for the user role a line in `ws_change_right_narrowed()` too. A kind with neither is closed: only the person who asked reads it. `tests/workspace_change_readers_test.php` holds the lists against every kind the code knows; `tests/workspace_change_open_test.php` asks them over tables.

Related: channel-readers-open-record.md, workspace-change-names.md, workspace-record-kinds.md, workspace-change-proposal-display.md
