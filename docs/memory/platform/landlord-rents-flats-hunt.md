---
name: landlord-rents-flats-hunt
description: Bug hunt of a small firm that lets flats (2026-12-24, #20235): the list of free flats, viewings, monthly rents and late payers, a rent that goes up, moving out; what was fixed, read clean, left
module: booking_messages
---

## Which story was walked?
- A firm in Germany (German, euro) on the Real Estate template lets flats: list, filters and a flat's page on a phone, a viewing asked for by the form and booked online, moved and called off by the firm; five tenants with an account each and monthly repeating invoices: one pays, one half, one twice, one late with a deposit on the account, one moves out in mid-month.

## What was fixed (#20235)?
- "Book a Viewing Online" on a flat's page opened a booking that named no flat: staff read "Viewing of a flat, 10:00" and nothing more. The notes start with the home's title now (`?about=`, `designer/booking-widget-confirm.md`).
- The page of a flat already let or sold still offered both viewing buttons (Real Estate 1.2.9, new installs).
- A template brings only the "confirmed" mail. A viewing called off or moved by the firm told the visitor nothing, Edit Booking only said "cancelled", and the move promised an e-mail and a text. Both say before the change that the customer hears nothing (`commerce/booking-move.md`); the warning after it is #20250's.
- A rent that goes up is a new invoice repeated; the old repeat ran on and both were billed. The card names the account's other running repeats (`erp/erp-repeat-and-signature-notices.md`).
- German and French lacked the words of the booking mail, its link and the move.

## What read clean?
- Address filters: rent up to "1.500" and "1.500,00", a day as 1.2.2027 or 2027-02-01, a flat with no day counts as free. `from` and `date` are reserved names: call the parameter something else.
- The viewing form: the flat filled in, the account opened, its page with the status.
- Runs of the repeats, a passive account (written nothing, told once on the bell), an end date; Aging, dashboard, overdue mail, a return of 16/31 of a month, the reconciliation letter: the same balances.

## What was left?
- A deposit taken on the tenant's account counts as money held: no overdue reminder goes and My Invoices sets it against the rent (`erp/erp-money-on-account.md`). Until decided, keep deposits on an account of their own.
- A typed invoice takes no line below zero, so "less your prepayments" cannot be written; a credit is a return of one invoice, by quantity (0,5161 of a month).
- A repeating invoice cannot name its month in a line.
- The agenda's cards do not show the notes. The booking mail writes the day in the site's date format, not the language's.
- Not walked: the repair in the Workspace, the agreement's signature, a notice to one house, private pages (read in the notes of earlier hunts only), a real mail server.

Tests: `tests/landlord_rents_flats_hunt_test.php`.

Related: docs/memory/designer/listing-until-sold-hunt.md, docs/memory/core/housing-estate-year-hunt.md, docs/memory/erp/service-contract-year-hunt.md
