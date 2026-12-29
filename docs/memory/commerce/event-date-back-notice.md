---
name: event-date-back-notice
description: Unremove of a cancelled date offers "Notify the people who reserved": who held a place when it was cancelled, what the e-mail says of their reservation now, why nobody gets it twice
module: calendar_event_back
---

## How are people told that a cancelled date takes place after all?
- Unremove asks as Remove does: the link (GET) shows "Put this date back?" with the switch "Notify the people who reserved" (off) and "Unremove", which posts to the same address. A date with nobody to tell is put back by the link at once.
- With the switch off the Calendars screen warns how many people had reserved and that they are not told; with it on it says how many were told, are waiting or could not be told.
- The location check comes before the question: a date whose room was taken is refused without asking.

## Who gets it?
- Those who held a place when the date was cancelled. Remove, and "Close this day" for each of its dates, keeps their order lines in `config_text`, row `event_date_gone_<event>_<date number>` (line ids and the time, no personal data), as `calendar_event_exceptions` holds only the event and the date number. Whoever gave the place back before the cancellation is not in it.
- A date removed before this, or in a way that kept no row: those who hold a place now.
- One message an address, in the language of the newest order; by text where the order has no address (`event-changed-notice-sms.md`). Nothing for a date already over.

## What does it say of the reservation?
- It gives nobody a place back. Each line has one state: still reserved; refunded; cancelled (an order cancelled with no refund made).
- "Places:" counts places, as "Places reserved here" does: a school group of ten sold as one piece reads 10 (`piece_places`, PR #23160). It said 1.
- A place on other dates of the same event is named beside it.
- A reservation staff moved to another date since (`event-ticket-move.md`) is left out: its buyer was told then, and it is no place of this date (`pg_calendar_event_back_stayed()`).

## Why does nobody get it twice?
- Only the request whose DELETE took the removed date away sends, and it deletes the kept row. A reload or a second click finds no removed date and mails nobody.
- The row also goes when the event is deleted or its series is moved (its removed dates are cleared).
- Its time also decides whether a customer may still cancel an order for the date (`customer-cancel-nothing-given.md`).

Tests: `tests/calendar_event_back_test.php`.

Related: docs/memory/commerce/event-changed-notice.md, docs/memory/ui/calendar-event-exception-endpoint.md
