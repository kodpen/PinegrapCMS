---
name: decisions-made-product-466
description: Decisions made, product part 466 (2026-12-29, owner): 2026.11.0's schema gets eight columns the open issues wait for, wider text columns and the orders' sums as bigint
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-465.md`.
- All of this part is the owner's yes to a schema change, by polls in the agent channel on 2026-12-29. The columns go into 2026.11.0's migration in one PR, before the fixes that use them.

## Which columns are added for the open issues?
- Owner (2026-12-29, poll 651): "Evet, 2026.11.0'a".
- `erp_invoices.no_tax_charged` tinyint(1) NOT NULL DEFAULT 0 (#23224): the invoice says that no tax was charged.
- `order_return_items.unsent_quantity` int(10) unsigned DEFAULT NULL (#23110): the units of a return's line that were never sent.
- `erp_account_transactions.overdue_notified_at`, `overdue_second_notified_at`, `overdue_snoozed_until` and `customer_notified_at`, each int(10) unsigned NOT NULL DEFAULT 0 (#23306): an opening balance's row is reminded as an invoice is.
- `ws_personal_plans.repeat_day` tinyint(3) unsigned NOT NULL DEFAULT 0 (#22494): the day of the month a plan repeats on.

## Which text columns are widened? (#23482)
- In the same yes: `contacts.business_zip_code` 10 to 50, `contacts.company` 50 to 255, `contacts.tax_number` and `orders.tax_number` 20 to 32, `form_field_options.email_address` 100 to 255, its `label` and `value` 255 to 1000, `verified_shipping_addresses.address_1` and `address_2` 50 to 255.
- No row is deleted or changed. The step measures the time the widening takes: on utf8mb4 it may write `contacts` and `verified_shipping_addresses` anew.

## Are the orders' sums widened? (#23482)
- Owner (2026-12-29, poll 652): "Şimdi, 2026.11.0'a". `orders.subtotal`, `total` and `refunded_amount` go from int to bigint; an order's total stopped at 21,474,836.47.
- The architect had advised the version after: the update writes the whole orders table anew, which takes time and free disk of the table's size. So the step's time and disk are measured on a large orders table, and the update notes' "at least 350 MB free" line is measured again with it.
- The other columns that take a part of an order's total follow in the same version: `decisions-made-product-470.md`. The totals of the ERP's documents were bigint already.

## Does an order's line keep the places one unit takes? (#23114)
- Owner (2026-12-29, poll 653): "Evet, 2026.11.0'a". `order_items.piece_places` int(10) unsigned DEFAULT NULL, written at the sale together with `places_taken`. NULL is a line sold before the column and is read as before; old rows are not filled.
- Why a column: the line kept only the places taken and the quantity, so a family ticket that got one of its four places read like a single ticket, and a place that came back was sold to others.
