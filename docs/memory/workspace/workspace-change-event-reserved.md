---
name: workspace-change-event-reserved
description: The card that deletes or moves a calendar event somebody has reserved: the places it names, the person's switch to tell the people who reserved, what the decision says afterwards
---

## What does the card of a calendar event with reserved places show?
- "Places reserved here: 3. …", the screen's own sentence (`pg_calendar_event_reserved_text()`), and the switch "Notify the people who reserved", off (#21401). Before, the card said nothing and nobody could be told from it.
- On a deletion, and on a change that writes the start, the end, all day or the location. With no place reserved, or for a new name alone, nothing is added.
- The same in a channel, on the assistant's work card and in its difference drawer, and in the panel's talk. It is a choice of the card (`workspace-change-choices.md`), declared by the kind calendar_event.

## Who is told, and when?
- The people the event's own screen would tell, through the same functions: `pg_calendar_event_notice_before()` before the write (a deleted event has no holders left to read), `pg_calendar_event_notice_send()` after it (`includes/workspace/change_event_reserved.php`).
- The rules of who gets it and when nothing goes out are in `commerce/event-changed-notice.md`.

## What does the decision say?
- How many were told by e-mail and by text, how many wait and how many could not be told; "The people who reserved were not told." with the switch off. Counts only: a channel has readers who may not open orders, so no name, address or number is kept or shown.
- After a deletion the card also names the orders that held places, by the right to orders (#24323, `commerce/order-screen-deleted-event.md`).
- Undo of a move puts the time back and tells nobody.

## What is not covered?
- A bulk change of calendar events shows neither the places nor the switch.

Tests: `tests/workspace_change_event_reserved_test.php`.

Related: docs/memory/commerce/event-changed-notice.md, docs/memory/workspace/workspace-change-choices.md, docs/memory/workspace/workspace-change-event-moved.md
