---
name: yearly-round-hunt
description: The bug hunt of a craftsman's yearly round (2026-12-28, PR #22981): reminding last year's customers, a private customer's home address on the invoice, the invoice and receipt on a phone, 29 February
module: contact_postal_block
---

## What was walked?
- A chimney sweep who comes to the same houses once a year: the group of customers due, a day's bookings, the day's list, the invoice and the payment at 390 px, a landlord who pays for a tenant, a yearly task on 29 February, the list of who was not visited.

## What was fixed?
- A private customer whose address stands only under Home got an ERP account with no address, so the invoice printed none. The account now takes the home address and, last, the home phone (`erp/erp-account-whole-address.md`), and Edit Account says so for accounts opened before (`erp/erp-account-postal-address.md`).

## What was left?
- The group rules "Last visit", "Has a booking ahead" and "Came for a service" match a booking by its e-mail address alone, so a customer booked by telephone counts as never visited: a `bug` issue (#22999), as other open PRs held the files. Until then a craftsman's "not visited" group is wrong for phone bookings.
- The contact lines on the account form (Linked records) and the contact search name the business city only.
- A booking holds no address: a contact with two houses tells them apart in the booking's notes.

## What was clean?
- On a sandbox: Bookings day and list, Edit Booking, Edit Contact, a contact group, a new invoice to the landlord's account for a tenant's house, one receipt in cash and one by card until the invoice was settled (tills and paid total right).
- A yearly task from 29 February falls on 28 February in a common year and on the 29th again in a leap year (run 2028 to 2033).
- By reading: a text message campaign writes once to a number two contacts share and leaves out who did not opt in.

Tests: `tests/erp_account_whole_address_test.php`, `tests/erp_account_postal_test.php`.

Related: docs/memory/commerce/booking-group-rules.md, docs/memory/erp/erp-account-postal-address.md
