---
name: xero-late-retry
description: How the Xero driver finds what an earlier try made before it writes again (Idempotency-Key gone): credit note Reference mark, createdByMyApp, payments read from the document
module: accounting_sync_xero
---

## Why is anything looked for?
- Xero keeps an `Idempotency-Key` for minutes only (`xero-service-facts.md`), while a row is sent again after ten minutes, hours, or by Try again days later. An answer lost on the way (timeout, 5xx, a killed pass) then made a second credit note, sale or part payment, and an ERP invoice failed for good on its own number.

## When is it looked for?
- `pg_accounting_sync_xero_tried($row)`: `attempts` above 0, or `updated_at` after `created_at` (Try again and a cancellation clear the attempts). A row's first try asks nothing.
- A failed look-up answers as a failed call with `unread`: nothing is written, and an exchange's row keeps the state it saved (`accounting-sync-exchange.md`).

## By what is each record known?
- Credit note (order refund, exchanged goods, ERP return): `Reference` = order number + the first 15 characters of the call's key (`pg_accounting_sync_xero_mark()`). The key names the operation, so a credit note made after a voided one has another mark.
- Order sale: `Reference` (the order number) and the total, a minor unit a line of room, among `createdByMyApp=true`: an invoice typed at Xero by hand is never taken. Two that match: neither is taken, the row fails and says to void the extra one.
- ERP invoice: `InvoiceNumber`, `createdByMyApp=true`. One cancelled after a lost answer is found so and voided.
- Payment, payout: `Payments` of the invoice or credit note itself, same amount and reference.
- Contact without an e-mail: `ContactNumber` and the same name (two sites can share a number). Items are always looked for by code.
- VOIDED and DELETED records, and ids another row holds, are passed over (`pg_accounting_sync_xero_untaken()`).

## What do Xero's own pages say?
- Read in its OpenAPI file, https://raw.githubusercontent.com/XeroAPI/Xero-OpenAPI/master/xero_accounting.yaml (2026-12-27): CreditNote `Reference` "ACCRECCREDIT only – additional reference number", given back by `GET /CreditNotes`; `where` "Filter by an any element"; `createdByMyApp` "you'll only retrieve Invoices created by your app"; `Payments` with Amount and Reference in the answers for one invoice and one credit note.
- Its page https://developer.xero.com/documentation/api/accounting/creditnotes is drawn by script and could not be read: how long a Reference may be, and how a quote is escaped in `where`, are not known, so quotes are left out. Not tried against a real organisation.

## What is not covered?
- A credit note sent before this change has no mark, so one whose answer was lost then is not found.
- QuickBooks: Intuit does not state how long a `requestid` is kept; nothing is looked for there.

## Tests
- `tests/accounting_sync_xero_late_retry_test.php`; the stand-in forgets its keys with the step `forget`.
