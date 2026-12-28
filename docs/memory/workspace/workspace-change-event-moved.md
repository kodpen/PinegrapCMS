---
name: workspace-change-event-moved
description: A repeating calendar event moved to another day by a Workspace change: its cancelled dates are cleared, the card says how many, a new clock time keeps them, Undo cancels them again
---

## What happens to a repeating event's cancelled dates when a Workspace change moves it?
- They are cleared when the first day changes, in one transaction with the event's new times (`ws_change_write_calendar_event()`, `includes/workspace/changes.php`). A cancelled date is stored by its number in the series (`calendar_event_exceptions`), so after a move the number would stand on a day nobody cancelled.
- A new clock time, a new end, or any other field keeps them. The rule is the event screen's: `pg_calendar_event_exceptions_moved()` (`ui/calendars-and-events-hunt.md`), asked through `ws_change_calendar_event_clears_dates()`. The repeat pattern is no field of the change, so only the start's date counts.
- When either write fails, both are taken back and the change is refused: "The event could not be saved."

## Does the person know before they approve?
- Yes: while the card waits, its warning line says how many cancelled dates take place again (`ws_change_calendar_event_dates_warning()`). This part is left out when the event has none, or when only the clock time changes. Before it the line says that the event repeats and that the change applies to all its dates (`workspace-event-repeat-told.md`).
- The assistant that proposed it is told the same line, so its answer does not say that the date stays cancelled (`workspace-change-card-warning-told.md`).

## Which ways of changing an event go through this writer?
- An approved card, the record drawer, a bulk change, a scheduled change and a flow's change: all of them reach `ws_change_write()`. The Site API and its MCP tool have their own writer (`api/api-calendar-event-move.md`).

## What does Undo do with the cleared dates?
- It cancels them again, in one transaction with the old start and end. A change applied at once keeps what it cleared beside its start item in `ws_ai_changes.fields` (`dates_was`: the numbers and the repeat pattern they count in, `ws_change_calendar_event_dates_keep()`); no column.
- It is refused with "The record changed after this change, so it cannot be undone." when a date was cancelled since the move, or when dates were cleared and the repeat pattern is another one since: a number then names another day.
- A change applied before this was kept has no `dates_was`: its Undo puts the times back and no cancelled date (`ws_change_calendar_event_dates_back()` gives null).
- The card's button in a talk, a channel or a task, Undo this run and `POST /workspace/changes/{id}/undo` all end in `ws_agent_change_undo()`.

## Is it said when nobody approved the move?
- Yes: the decision message of an applied move carries the sentence about cancelled dates, with the number the write really cleared.

## What did it fix?
- Before, the move left the numbers alone (#19516): a weekly event with date 3 cancelled, moved a week on, lost another day and got the cancelled one back. Test: `tests/workspace_change_event_moved_test.php`.
- Undo gave back the times alone, so dates the shop had cancelled took place again (#19794).
