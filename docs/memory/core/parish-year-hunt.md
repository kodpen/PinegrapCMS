---
name: parish-year-hunt
description: Bug hunt of a small congregation's year (2026-12-28), the seams between gifts, hall lets, deposits, the yearly account and an erasure: two faults fixed, what read clean, what was left
---

## What was looked at?
- A made-up congregation on a sandbox: four people on one e-mail address, gifts on the site and in cash at the door, a gift taken back, a hall let with a deposit, the invoices, and one of the four erased. The rest was read in code. Each feature had its own hunt before; only where they meet was looked at.

## What was fixed? (#22791)
- A person was erased while a finished order had no invoice: it left "Orders without an Invoice" and could not be invoiced any more. The erasure now names such orders first (`erasure-open-books.md`).
- The same with a deposit still held: the account became "Deleted customer" and nothing said whose money it was. Named first too.

## What read clean?
- Erasing one of four people on a shared address: the other three keep contact, orders, invoices and accounts; the erased person's invoices and receipts stay with replaced fields.
- The Order Report by giver and with a gift taken back; subscriptions of an erased person ("Still to come", ended by the erasure).
- The calendar's room check with a moved or removed day, the week's calendar file, closing a day, copying a weekly event.
- A volunteer's papers after an erasure; the retention rule of passive contacts, which leaves ERP accounts alone.
- The orders button of a contact, which asks for the shop right.

## What was left?
- Issue #22804: a contact deleted by hand loses its order without an invoice in the same way; whether it is refused needs a decision.
- No fault, only a feature that is not there: a newsletter in two languages is two campaigns; a room let as a booking does not see a calendar event in the same room; no yearly receipt per giver.
- Not walked: a bank transfer without a name from a statement to the year's figures, the roof's quotes and instalments, the reduced trip fee in exports, what a volunteer with narrow rights reads of gifts.

Related: docs/memory/core/erasure-open-books.md, docs/memory/core/housing-estate-year-hunt.md, docs/memory/commerce/supporter-gives-hunt.md
