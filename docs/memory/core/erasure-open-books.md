---
name: erasure-open-books
description: What the erasure screen says first of the books left open: orders without an invoice, which hold the erasure; deposits held and a balance the person owes or is owed, which do not
module: privacy_open_books
---

## What is said before the erasure?
- With accounting on, "Where the name may still stand" (Erase a Person's Data, and the Answer tab of an erasure request) first names what should be settled while the person is still known, each with links:
  - the orders that wait for an invoice: "after the erasure no invoice can be issued for these orders, and they leave the list of orders without an invoice";
  - each deposit still held, per ERP account and currency, with its receipts: "the account no longer says whose deposit it is";
  - each ERP account whose balance is not zero, without the deposits held: "The person still owes you …" (collect it or write it off first) or "You owe the person …" (pay it back first), with a link to the account.
- The deposits and the balance are a warning: the erasure runs. An order that waits for its invoice holds it: `pg_privacy_erase()` answers `invoice` and writes nothing (`contact-delete-refusals.md`).

## Why?
- An order's buyer is its contact. The erasure sets `orders.contact_id` to 0; without an account on the order, `erp_order_has_buyer_sql()` drops it from "Orders without an Invoice" and "Invoice an Order", and `erp_invoice_from_order()` answers `no_contact`. Profit and loss, "Count orders without an invoice", still counts it.
- The ERP account becomes "Deleted customer" and keeps the deposit, which can still be given back, but nobody can read to whom.
- Before, neither screen said a word of either (#22791).
- An unpaid invoice was taken without a word too: the account lost its name, address and e-mail, so no reminder could be sent and the bank's payer name matched nobody (#23035).

## Where is it?
- `pg_privacy_open_books_scope()` fills `$scope['to_invoice']` (order id => number) and `$scope['held_deposits']` (`text`, `receipts`) and `$scope['open_balances']` (`account`, `text`) before anything is written; `pg_privacy_open_books_html()` draws them, before the run only, as the VAT numbers that cannot be shown afterwards (`privacy_vat_ids.php`).
- The orders: `erp_order_to_invoice_sql('waiting')`, so not one from before the books start, one marked "Invoiced outside Pinegrap" or a cancelled one. One with an account of its own on it (a counter sale) keeps its buyer and is not named.

## What about a contact deleted by hand?
- It is refused for the same orders (`contact-delete-refusals.md`).

Tests: `tests/privacy_open_books_test.php`.

Related: docs/memory/core/contact-delete-refusals.md, docs/memory/core/personal-data-erasure.md, docs/memory/erp/erp-books-start-date.md, docs/memory/erp/erp-held-deposit.md
