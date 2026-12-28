---
name: erasure-open-books
description: What the erasure screen says before it runs of the books left open: orders with no invoice yet, which nobody can invoice afterwards, and deposits still held for the person
module: privacy_open_books
---

## What is said before the erasure?
- With accounting on, "Where the name may still stand" (Erase a Person's Data, and the Answer tab of an erasure request) first names what should be settled while the person is still known, each with links:
  - the orders that wait for an invoice: "after the erasure no invoice can be issued for these orders, and they leave the list of orders without an invoice";
  - each deposit still held, per ERP account and currency, with its receipts: "the account no longer says whose deposit it is".
- It is a warning. The erasure runs as before and nothing is refused.

## Why?
- An order's buyer is its contact. The erasure sets `orders.contact_id` to 0; without an account on the order, `erp_order_has_buyer_sql()` drops it from "Orders without an Invoice" and "Invoice an Order", and `erp_invoice_from_order()` answers `no_contact`. Profit and loss, "Count orders without an invoice", still counts it.
- The ERP account becomes "Deleted customer" and keeps the deposit, which can still be given back, but nobody can read to whom.
- Before, neither screen said a word of either (#22791).

## Where is it?
- `pg_privacy_open_books_scope()` fills `$scope['to_invoice']` (order id => number) and `$scope['held_deposits']` (`text`, `receipts`) before anything is written; `pg_privacy_open_books_html()` draws them, before the run only, as the VAT numbers that cannot be shown afterwards (`privacy_vat_ids.php`).
- The orders: `erp_order_to_invoice_sql('waiting')`, so not one from before the books start, one marked "Invoiced outside Pinegrap" or a cancelled one. One with an account of its own on it (a counter sale) keeps its buyer and is not named.

## What about a contact deleted by hand?
- The same order is lost when the contact is deleted on the Contacts screens; that is an open issue (#22804), as a refusal needs a decision.

Tests: `tests/privacy_open_books_test.php`.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/erp/erp-books-start-date.md, docs/memory/erp/erp-held-deposit.md
