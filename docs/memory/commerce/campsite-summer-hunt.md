---
name: campsite-summer-hunt
description: Bug hunt of a campsite's summer (2026-12-28, #22678): stays by the night, the levy and the meter on the bill, the kiosk, season guests; the ways the product has, fixed, read clean, left
module: event_check_in, event_check_in_list
---

## Which story is walked?
- Sixty pitches, five cabins, a kiosk and twenty guests who stay from April to October, with made-up data: where one feature meets another.

## Which ways does a campsite have?
- A stay: a repeating calendar event of several days with limited places, sold as a product (bookings are at most one day long), or the Campsite template's request form, or invoice lines.
- The levy: an invoice line "Paid on the customer's behalf", or a ticket kind that takes no place.
- Electricity: a line of 37.6 KWH at 0.3475 (`unit_price_fine`). A season contract: a quote and a repeating invoice.
- A kiosk product that is also an event's ticket kind is not sold without a date (`event-ticket-only-by-date.md`): the kiosk needs a product of its own.

## What was fixed (#22678)?
- The arrivals list on Ticket check-in did not say what a ticket was: a pitch, the levy for 28 nights and an ice cream of one order all read "ticket 1 of ..." under the guest's name, also in the file and on a scan. Each names its kind now (`event-check-in-list.md`).

## What was tried on a sandbox and is clean?
- Checkouts with kinds and offers, then moves, fewer pieces, deposits, invoices, returns, cancels and restores in random order: places, totals and the account agree.
- The bill with two VAT rates, the levy without VAT and the meter line: rounding, an invoice returned in fractional parts, the VAT report, profit and loss.
- 25 season guests with instalments, late receipts, part returns, reminders and late fees against a sum of their own, day by day.
- 20 stays with kiosk bills put on the account or split, then one receipt at the end.
- A quote to an invoice to its repeats; Visitors by kind; page dates over the clock change.

## What was only read?
- Cash rounding, closing a day of storm, the reminder before an event, the price of an early-booker offer on the event page.

## What was left?
- Missing features, no faults: a least stay, arrival on Saturdays only, a price by the day inside one stay, "check in all" for a family.
- Not tried: a cabin freed by a move and its waiting list, a quote accepted and paid online, the template's request with a signature, closing the site's pages until spring.

Tests: `tests/event_check_in_list_test.php`.

Related: docs/memory/commerce/event-check-in-list.md, docs/memory/commerce/event-ticket-kinds.md, docs/memory/commerce/rental-shop-hunt.md
