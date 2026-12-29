---
name: touring-theatre-hunt
description: Bug hunt of a touring theatre company (2026-12-29): one play in towns with other time zones and currencies, tickets by kind, moved and cancelled dates, two tills, a venue's invoice, expenses
---

## What was walked?
- One play on fifteen evenings in five towns, two of them in another time zone than the site, tickets by kind (a family ticket, a school group), dates moved, cancelled and put back, sales at the door with tills in two currencies, a venue's invoice in pounds and the actors' expenses. On a sandbox with the ERP.

## What did it fix (PR #23160)?
- The mail that a removed date takes place after all said "Places: 1" to a school group of ten: it counted tickets. It counts places now (`event-date-back-notice.md`).
- `calendar_event.reserved`, `.reservation_moved`, `.reservation_reduced` and the API's reservations list told only `quantity`, so the Workspace template "Prepare for a big group" never started for a school group. They tell `places` too (`docs/memory/api/api-calendar-locations-reservations.md`).
- Create Order listed the pound till for a euro sale and completed it: the money stood in no till and the invoice stayed open. Only tills in the base currency are offered, and another one is refused before the sale is made, over the API too (`counter-sale-base-currency.md`).

## What read clean?
- Times on the ticket, the calendar file, the order page, the reminder, the door list and the API, the night the clocks change included.
- A date moved, removed, put back, an event deleted: buyers told, places given back, the old reminder cancelled, the new one with the new date.
- A ticket of a counter sale moved to another town before and after one of two was returned; the refund, its return invoice (one piece filled in) and the way to the till.
- Tills in two currencies: transfer, an invoice in pounds paid at another rate, a pound expense with and without a rate, the lists of the other money screens (each names its currency or refuses).
- Orders of a visitor in pounds: page, receipt, mails, return, store credit.
- "Visitors by ticket kind": pieces, refunds and people.

## What is decided or missing, so no fault?
- An event has no time zone of its own: its hours are on the site's clock. A counter sale is in the base currency.
- A transfer between two pound tills on a day with no recorded rate is refused (`docs/memory/erp/erp-transfer-two-currencies.md`).
- There is no till count at the end of an evening, no invoice in instalments and no ticket for three plays in one.

## What was left?
- Not walked: stock taken to a tour warehouse and back, Workspace templates and guests, the press list's mail, MCP. Each has hunts of its own.

Tests: `tests/calendar_event_back_test.php`, `api_calendar_locations_test.php`, `api_order_reservations_test.php`, `workspace_flow_reservation_told_test.php`, `local_sale_payment_test.php`, `api_orders_create_test.php`.
Related: docs/memory/commerce/theatre-season-hunt.md, docs/memory/workflow/bug-hunt.md
