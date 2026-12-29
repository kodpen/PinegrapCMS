---
name: decisions-made-schema-142
description: Decisions made, schema part 142 (2026-12-29, three owner polls): eight new columns the open issues wait for, and twelve wider columns, an order's three sums as bigint among them, in 2026.11.0
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-141.md`.

## Which columns that open issues wait for go into 2026.11.0?
- Owner (2026-12-29): yes, all of them. New, without a key and with no row filled:
- `erp_invoices.no_tax_charged` (#23224): 1 = issued while the shop charges no tax and every line is without tax.
- `order_return_items.unsent_quantity` (#23110): how many of the returned units had never left the shop when the return was refunded. NULL = refunded before the update, read as today.
- `erp_account_transactions.overdue_notified_at`, `overdue_second_notified_at`, `overdue_snoozed_until`, `customer_notified_at` (#23306): the same four `erp_invoices` has.
- `ws_personal_plans.repeat_day` (#22494): the day of the month a monthly or yearly plan keeps; 0 = its first day says it, as today.
- `order_items.piece_places` (#23114), int unsigned NULL: how many places of a booking one unit of the line takes. NULL = sold before the column, read as today; no old row is filled.

## Which columns become wider? (#23482)
- Owner (2026-12-29): the text columns, and an order's sums now rather than after the release.
- `contacts.business_zip_code` 10 to 50, `contacts.company` 50 to 255 (part 80 had left it at 50), `contacts.tax_number` and `orders.tax_number` 20 to 32.
- `orders.subtotal`, `total`, `refunded_amount`: int to bigint. 21,474,836.47 was the largest order, a small sum in some currencies.
- `form_field_options.email_address` 100 to 255, `label` and `value` 255 to 1000.
- `verified_shipping_addresses.address_1`, `address_2` 50 to 255.
- Only these. A column that receives a copy of one of them and is narrower was named in the PR; the owner had those widened too (`decisions-made-product-470`).

Related: docs/memory/workflow/decisions-made-schema-80.md, docs/memory/release/columns-open-issues-step.md
