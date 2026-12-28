---
name: workspace-change-readers
description: Who reads a change card's values, also of a bulk change and of a job's rows: the kind's right and the gate of its record, by the function the decision asks; a kind with neither is closed
---

## Who reads the values on a change's card?
- `ws_change_sees()` (`includes/workspace/change_names.php`). A kind with a right: whoever holds it; one of `ws_change_right_narrowed()` also asks its record, below. A kind without one: whoever may open the record the change is on. Managers read what their role opens.
- Who asked reads by this rule once there is a record (`workspace-change-asker.md`).
- The others see its kind in words (`ws_change_kind_said()`) and state: no name, tag, value, reason or refusal, but for what the site shows (`workspace-change-public-side.md`). A guest is given no change cards.
- The rule is `channel-readers-open-record.md`'s: the card and the decision ask one function, `ws_change_people_open()`.

## Which kinds ask their record beside their right?
- `ws_change_right_narrowed()`, by its screen's rule for the user role.
- A submitted form, its translation and its review date: the edit right of the form's folder.
- A contact: a contact group given to the reader. A contact group and its members: that group. A campaign: its maker. A calendar: given to the reader. An event location, a new contact, contact group or calendar: the managers.
- A calendar event: one of the reader's calendars, a new one the calendars it names. Its card names the reader's own calendars alone (`ws_change_reader_field()`).

## Who reads the card of a bulk change?
- `ws_change_sees_many()`: the kind's right; for a kind that asks its record, and for pages and files, every record it reaches (`ws_bulk_reached()`: applied, those it was on; waiting, those it would reach now; and those its rows name), as many queries for 1,000 as 1. Single cards of a page ask a kind once (`ws_change_rows_reached()`).
- E-mail conversations, tasks and plan items: the rows the reader sees (`ws_ai_mk_sample_for()`, `ws_bulk_work_rows_for()`).

## Who reads the rows of a job's card?
- `ws_assist_card_closed()`: a record the reader could not open is "A record", without its question, answer and note, on the job's card and on the job's record alike. The person it runs for reads by the same rule.

## Which gate does a kind without a right ask?
- A booking: `ws_change_allowed()`. An e-mail conversation: `ws_ai_mk_sees()`. A task's note and a time entry: `ws_ai_tk_sees()`. A board's kinds: `ws_ai_bk_sees()`.
- The kinds of `ws_change_record_gated()`: `ws_change_reader_record()`.
- The kinds of `ws_change_place_gated()`: `ws_change_place_reached()`. An e-mail answer follows its conversation; a channel, a channel's file, note, memory and Word file that channel; a task and what is on it that task; a page, its text, its publishing, a new page or form, a file, a folder, a translation and a comment the edit right of the folder; a menu item its menu; a plan item the team, as on the calendar.
- A redirect and a translation update: the managers. A review date: the managers, and the user role on an item that is theirs and that they may edit, as on Content review.
- A record not made yet: who asked, and whoever reaches the place its fields name or, for one that lies in a folder, may edit that folder (`ws_change_folders_of()`). A short link and a glossary term: whoever may make one. A new task without a channel: who asked.
- The kinds of `ws_change_channel_read()` (a copy of a channel's note, a site setting, the person's own status and quiet hours): whoever reads the card's channel.

## What does a new kind need?
- A right in `ws_change_types()`, or a line in one of these functions; a right that is narrowed for the user role a line in `ws_change_right_narrowed()` too. A kind with neither is closed but to who asked. Tests: `tests/workspace_change_readers_test.php`, `tests/workspace_change_open_test.php`.

Related: channel-readers-open-record.md, workspace-change-names.md, workspace-record-kinds.md, workspace-change-proposal-display.md
