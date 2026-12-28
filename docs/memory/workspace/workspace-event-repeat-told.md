---
name: workspace-event-repeat-told
description: A repeating calendar event is told with its rule, how many dates it has and the last one, in the assistant's reads, the Site API and on the change card that moves it
module: calendar_event_days
---

## How does the assistant learn that a calendar event has more than one date?
- From one ready English sentence, `repeats`, beside the fields: "Repeats daily: 3 dates in all, 2026-12-28, 2026-12-29, 2026-12-30. The start and the end given are those of the first date; a change of them applies to every date." An event of one date has no `repeats`.
- For the site's own assistant each date has its day, `2026-12-28 (Monday)` (`assistant-weekdays-told.md`); an application reads the bare dates.
- It stands in `search_records` (first results with details, and the filtered search), `read_record` and `read_module`, and in the Site API's record answer. It is no field of the change: `fields` holds what a proposal may set, and a repeat rule is not one.
- `recurrence.summary` of the calendar events resource (Site API, MCP) is the same sentence. `times` there counts the repeats after the first date, so "3 dates" is `times` 2.

## Which function works out the dates?
- `pg_calendar_event_days_facts()` in `includes/fn/calendar_event_days.php`, over the calendar's own walk `pg_calendar_event_dates()` (`ui/calendar-repeat-walk.md`): no second copy of the rule. `pg_calendar_event_days_told()` makes the sentence for a model.
- Removed dates (`calendar_event_exceptions`) are not counted; the sentence says how many there are, and says so when the first date itself is removed, as the stored start is still that day.
- Up to 12 dates are listed; of more, the first and the last. A stored count above 2,000 (older rows; the form takes 999) is told as a number and never walked.

## What does the change card say?
- When the start or the end changes: "This event repeats daily: 3 dates in all, the last now on 12/30/2026. The change applies to all of them." (`ws_event_repeats_move_said()`, `includes/workspace/event_repeats.php`, through `ws_change_calendar_event_dates_warning()`). "Now", because the last date moves with the first. Then the result (below). As with every card that has a warning, Apply asks once more with the same sentence.
- The line about cancelled dates that take place again (`workspace-change-event-moved.md`) follows it. A change of the name or the text has no line.
- The assistant that proposes the move is told both lines (`workspace-change-card-warning-told.md`).

## Does the card say which dates the event has after Apply?
- Yes (#22728): "After the change it has 6 dates: …", each date up to 12, else the count, the first and the last; a new clock time or end: "Its dates stay the same." Last, the new days of the dates that are no longer cancelled (`ws_event_repeats_move_result()`). The assistant otherwise worked them out from the dates it had read, which lack the removed one, and named the old last date.
- They come from `pg_calendar_event_days_facts()` with the new start, and the cancelled ones are dropped by the write's own rule (`ws_change_calendar_event_clears_dates()`). A count too large to walk has no such sentence.
- The repeat rule and a single date of a series cannot be proposed on a card, so nothing is said of them.

## What does the card of a deletion say?
- "This event repeats: all its 3 dates are deleted, the last now on 12/30/2026.", before the line about the record deleted for good (`ws_event_repeats_delete_said()`, #22704).

## What is left as it was?
- A change applied at once, without a card, keeps its decision message: it names cleared dates only.
- How a range of days finds such an event by any of its dates: `workspace-event-search-any-date.md` (`search_records`), `api/api-calendar-events-window.md` (the Site API's list, `read_module`).

## What did it fix?
- #22307 (PR #22319): the assistant told a three-day event as an event of one day, and the card that moved it did not say its other days move too. The reads gave the first start and end alone. Test: `tests/calendar_event_days_test.php`.
