---
name: accounting-after-december-hunt
description: Bug hunt (2027-01-01) of what QuickBooks, Xero, Paraşüt and İşbaşı are sent after December's changes: shared invoices, restored orders, deposits, currencies; fixed, clean, left
module: accounting_sync, accounting_sync_changes, accounting_sync_payout, accounting_sync_xero, accounting_sync_quickbooks, parasut
---

## What was tried, and how?
- Books in memory for Xero and QuickBooks (`tests/helpers/accounting_exchange_run.php`), and the sandbox's database with the real order, ERP and job functions against the same stand-in for Xero. No real service.

## What was fixed? (PR #24030)
- ERP on, a receipt's money moved after it was sent: the service kept it on the first invoice, so a cancelled invoice could not be voided at Xero, the new invoice of a restored order stayed unpaid, and a deposit set against an invoice never arrived.
- ERP off, a payment taken back, a cancel that voided the payment or was marked as refunded, and a refund that came back: the books kept the sale or the refund.
- A return invoice cancelled after its refund was paid out could not be voided at Xero.
- The order screen's Paraşüt invoice of an order charged in another currency went as the same figure in the shop's own.
- How it works now: `api/accounting-sync-changes.md`, `erp/erp-parasut-legacy-invoice.md`.

## What read clean?
- One invoice for three orders: one document that names all three, two receipts, one line of the second order returned and paid back; each once, tax to the cent.
- An order cancelled without its money given back and then restored: nothing is sent, one sale stays.
- A charge settled later is sent as any paid order (`pg_order_mark_paid()`); an unclear refund writes its row only once it is settled.
- A euro order with the ERP on goes in euros. A buyer whose account is a contact is found by the account's row, else by e-mail.
- Paraşüt and İşbaşı get invoices alone, no receipt or refund; a cancelled order gets none, a shared invoice goes as one document (read, and their unit tests).

## What was left as an issue?
- #24041: a shop whose home currency is not the lira sends Paraşüt and İşbaşı the rate to its own currency (1) as the lira rate.
- #24042: ERP off, a refund or return that names lines went to Xero and QuickBooks over the whole order's tax rates; since #24076 at the lines' own (`api/accounting-sync-refund-lines.md`).

Related: docs/memory/commerce/accounting-sync-hunt.md, docs/memory/api/accounting-sync-rules.md
