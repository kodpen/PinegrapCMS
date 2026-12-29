---
name: pest-control-firm-hunt
description: Bug hunt of a pest control firm (2026-12-29, #23348): a paid visit booked on a phone, a six-week contract, the signed visit report, a guarantee visit, branches with one payer, erasure; no fault found
---

## Which story is walked?
- Six technicians, restaurants under a yearly contract and homes that call once, on a sandbox at 390 and 1440 px: booking with a deposit, traps sold in the shop, a repeat every six weeks, a report with twenty traps, a photo and a signature, a free second visit, the money, the review of the year.

## What was fixed?
- Nothing: no fault a visitor or the firm meets was found that is not already held elsewhere.

## What was run clean?
- Booking on a phone: service, person, day, hour, deposit with "Pay on arrival", the mails; the customer moves the visit and calls it off (the unpaid deposit order goes with it); inside the notice time the page refuses both and shows the deposit as paid.
- The visit report as a classic custom form: twenty required choices, photo, signature; paper page and mails show every answer. A visitor who is not signed in gets neither the photo nor the signature file by its address.
- A dropped line: after Back the answers stand, the form asks for the signature and the photo again, and it is sent.
- A contract for five branches as one invoice with a discount a line, one transfer set against the older invoice, one branch's month taken back: Accounts, Aging report, Invoices, the receipt and the reconciliation letter give the same figures.
- A guarantee visit: an invoice of 0 asks before it is issued, reads "Paid", and can be returned.
- Money taken in cash into a technician's own till and handed to the bank: Cash flow leaves the transfer out of its totals.
- A product only members may see (its group listed on a members page alone): its address, the group, the search and the sitemap keep it from a visitor. A file linked in a product's text opens.
- Personal data erasure's first screen for a home customer: records, kept PDFs and the coming visit that will be cancelled are named; an order without an invoice stops it.

## What was read clean?
- The six-week repeat (`recurrence.php`): counted from its first day, a holiday copy moves without drift, the end date moved later, a stop and a new start. Repeating invoices (`invoice_recurring.php`): a closed month, a cancelled source, the end date.

## What is so on purpose?
- A customer's mail of the report goes to the signed-in technician unless the client's e-mail field is connected to the contact's address.
- Erasing by a client's address typed in a report with another sender empties that field alone; the client's name and signature stay in the record (`core/personal-data-request-one-person.md`).
- One contact at an address and an account of another name there: both are taken, as "Who is meant?" starts with the contacts' names (same file).

## What was left?
- A report whose first send did reach the site is stored twice after the second send: #23257 works on forms sent twice.
- Missing features, no faults: a signature field on a designer form or a "Table question" on a classic one, so no form holds both; a batch and a last day of use on a product; branches under one paying account; a guarantee visit tied to the first one; a chart of a Data table by month from its dates.
- Not walked: card payment (no gateway on the sandbox), an e-invoice, a deposit order set against a later invoice, stock used from a van (`erp/cleaning-firm-month-hunt.md` ran it), the confirmed erasure, a report in a second language.

Related: docs/memory/workspace/lift-maintenance-hunt.md, docs/memory/erp/service-contract-year-hunt.md, docs/memory/commerce/booking-deposits-hunt.md, docs/memory/designer/signature-fields-hunt.md
