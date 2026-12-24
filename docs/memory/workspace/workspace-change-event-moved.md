---
name: workspace-change-event-moved
description: A calendar event moved to another day by a Workspace change (an assistant's card, the record drawer): its cancelled dates are cleared, the card says how many, a new clock time keeps them
---

## What happens to a repeating event's cancelled dates when a Workspace change moves it?
- They are cleared when the first day changes, in one transaction with the event's new times (`ws_change_write_calendar_event()`, `includes/workspace/changes.php`). A cancelled date is stored by its number in the series (`calendar_event_exceptions`), so after a move the number would stand on a day nobody cancelled.
- A new clock time, a new end, or any other field keeps them. The rule is the event screen's: `pg_calendar_event_exceptions_moved()` (`ui/calendars-and-events-hunt.md`), asked through `ws_change_calendar_event_clears_dates()`. The repeat pattern is no field of the change, so only the start's date counts.
- When either write fails, both are taken back and the change is refused: "The event could not be saved."

## Does the person know before they approve?
- Yes: while the card waits, its warning line says how many cancelled dates take place again (`ws_change_calendar_event_dates_warning()`). No line when the event has none, or when only the clock time changes.

## Which ways of changing an event go through this writer?
- An approved card, the record drawer, a bulk change, a scheduled change and a flow's change: all of them reach `ws_change_write()`. The Site API and its MCP tool have their own writer (`api/api-calendar-event-move.md`).
- "Undo" on a change an agent applied puts the times back, not the cleared dates: the change row keeps the fields, not the event's cancelled dates (#19794).

## What did it fix?
- Before, the move left the numbers alone (#19516): a weekly event with date 3 cancelled, moved a week on, lost another day and got the cancelled one back. Test: `tests/workspace_change_event_moved_test.php`.
