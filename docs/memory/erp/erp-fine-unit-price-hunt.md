---
name: erp-fine-unit-price-hunt
description: Unit prices finer than a hundredth read through every document, service, file, API and assistant door of the ERP (2026-12-28): the one fault found, what read clean, what was not run
---

## Where did a price such as 0.004 still lose its decimals?
- In one read: `POST /erp/invoices/{id}/recurrence` (mode `issue`) read the invoice's lines without `unit_price_fine`. In another currency its 409 `zero_price` said of a line of 1 x 0.004 "its product is priced in USD", as if no price had been typed. It reads whole rows now, as the panel's start does.

## Which way does a new read of lines lose it?
- A SELECT that names `unit_price` alone: `erp_price_exact()` then answers the hundredths and nothing warns. Read the whole row, or name `unit_price_fine` where `pg_schema_has()` finds it (`hours_list.php`).
- `erp_invoice_recurring_make()` still names the columns without it: only the lines' names go into "Issued with lines at 0.00", so nothing is lost there.

## What was read and held?
- By reading, not by running: the price box and its script, a typed line, an account's price, stock cost and Profit and loss, quotes, templates, purchase orders, returns, repeats, hours, the printed document, export files, the accounting services, an incoming e-invoice, the API, the assistant's proposals and the move to another base currency.
- No real accounting service was called and no document was issued on a running site.

Tests: `tests/erp_zero_price_asked_test.php`.

Related: docs/memory/erp/erp-fine-unit-prices.md, docs/memory/erp/erp-fine-unit-price-lines.md, docs/memory/erp/erp-zero-price-asked.md
