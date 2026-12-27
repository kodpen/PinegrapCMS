---
name: calendar-close-day-proposed
description: Closing a calendar day as a change card (kind calendar_day) an assistant or an application proposes: who presses, what the card names, a long closing, the flows
---

## May an assistant or an application close a day?
- Architect (2026-12-27): it proposes, a person with the right to the events presses. No API call closes a day: it takes many dates off and mails many buyers at once.
- The card is the kind `calendar_day` (`includes/workspace/change_calendar_day.php`): the day alone, tier 3, asked every time whatever the leave, no undo. Proposed with `propose_change` or `workspace.changes.propose`, under `calendars:write`.

## What does the card say, and what does Apply close?
- The waiting card names the dates and how many people are told by e-mail, by text message or have to be called, counted when it is shown (`ws_change_calendar_day_warning()`).
- Apply closes the dates of the day that are open then and that this person may take off, with `pg_calendar_day_close_start()` and `_step()`: the window's own functions, locks and messages.

## What of a long closing?
- Apply goes on for 20 seconds (`WS_CALENDAR_DAY_SECONDS`). What is not through stays half done, the card fails with where to go on: Calendars, "Close this day". Applied again it goes on with it.
- The result waits on the Calendars screen, with the orders and whom to call, as after the window.

## Which flows start on it?
- `calendar_day.closed` (about no record), `calendar_event.reservation_moved` and `calendar_event.reservation_reduced` (about the event) start a flow for the calendars right, whoever did the change.

Tests: `tests/workspace_change_calendar_day_test.php`.

Related: docs/memory/commerce/calendar-close-a-day.md, docs/memory/commerce/event-ticket-changes-api.md, docs/memory/workspace/pinegrap-ai-overview.md
