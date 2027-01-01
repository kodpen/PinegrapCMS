---
name: accounting-sync-refund-lines
description: At which tax a refund goes to Xero and QuickBooks with the ERP off: one that names its lines (a return, a refund by lines) at those lines' own rates and tax, one of an amount over the whole order
module: accounting_sync_exchange
---

## Which tax does a refund carry in Xero and QuickBooks (ERP off)?
- Architect (2027-01-01): a refund that names its lines, a return's or a refund by lines, carries those lines' own rates and tax, the same the Tax Report takes off (#24042, PR #24076).
- Before, it was shared over the whole order's rates: a book of 22.06 with 2.01 of tax at 10 %, sold beside a cup at 20 %, went back with 3.08 of tax at both rates, so the period's VAT differed from the Tax Report.
- An amount that names no lines is shared over the whole order's rates: nobody said which goods came back. So is a note that names only shipping, or a line the order does not hold, as in the Tax Report.

## How is it worked out?
- `pg_accounting_sync_refund_shares()` asks `pg_accounting_sync_exchange_parts()`: one walk over the order's returns, refunds by lines and exchanges, oldest first. The last refund of a return takes the rest of its tax.
- The tax of the pieces comes from the Tax Report's `pg_tax_report_pieces()`, given the lines as the sale was sent; it is not worked out a second time. Which lines a refund names: `pg_credit_points_screen_noted()` on the note, or the return's `order_return_items`.
- Money above the goods' worth comes off the shipping and surcharge lines (`pg_accounting_sync_named_take()`), what those do not hold over the whole order. A cent a piece above it stays with the goods: a third of 100.01 is 33.34, 33.34 and 33.33.
- A return that paid an exchange order keeps its own rule for money above its goods: over the whole order.

## What of records from before?
- Sent ones stay as they are; waiting ones go by this rule.
- Known limit: when an exchange order is cancelled, or an order is cancelled with money no refund row holds, the record of the rest is the sale less its refunds by this rule. Where one of those was sent by the old rule the totals agree, the tax by rate does not.
- Known limit: after a refund by lines, an amount refund of the rest still takes from every rate.

## What was not tried?
- No live company. Tests: `tests/accounting_sync_exchange_test.php` (`test_books_named_lines_*`, `test_books_amount_refund_*`).

Related: docs/memory/api/accounting-sync-exchange.md, docs/memory/commerce/tax-report-orders.md, docs/memory/commerce/order-refund-lines-without-erp.md
