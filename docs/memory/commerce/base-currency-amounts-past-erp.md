---
name: base-currency-amounts-past-erp
description: Base currency count, past records of the ERP: invoices, ledger, tills, cheques, expenses, quotes, costs, order profit; the old code stays, each *_base figure is relabelled
module: store_currencies
---

## How does an ERP document differ from an order?
- It writes the base's code out (`USD`), with `exchange_rate` 1, and a second figure `*_base`. After a move the document keeps its code and prints its own amount right; every `*_base` figure is in the old base and is printed and added as the new one.
- An invoice in a third currency has a rate and a `*_base` to the old base, like `orders.charged_rate`.

- The move's job converts these rows (`base-currency-move-erp.md`); "After a move" below is a base changed without it.

## Which ERP records hold an amount?
All minor units, `BIGINT`. Marks: `base-currency-amounts.md`.

| # | Column | Own code or rate | Read by | After a move |
|---|---|---|---|---|
| 1 | `erp_invoices` totals, paid_total | currency, exchange_rate | invoice, PDF, API | own amount right [T] |
| 2 | `erp_invoices.grand_total_base` | none, base | ledger, aging, late fee, credit limit | relabelled [T] |
| 3 | `erp_invoice_items` prices, taxes, totals | the invoice's | profit, VAT report, stock cost | `erp_accountant_base()` turns the line at rate 1: 10.00 USD is 10.00 EUR [T] |
| 4 | `erp_account_transactions` amount, amount_base | currency, exchange_rate | statement, balance | amount right, amount_base relabelled [T] |
| 5 | `erp_settlements` amount, amount_base | none (the invoice's) | paid state, exchange difference | as 4 [T] |
| 6 | `erp_cash_transactions` amount, amount_base | currency, exchange_rate | till, cash flow | as 4 [T] |
| 7 | `erp_cheques` amount, amount_base | currency | cheques, cash forecast | as 4 [R] |
| 8 | `erp_expenses` net, tax, total and their *_base | currency, exchange_rate | expenses, VAT, profit | as 4 [T] |
| 9 | `erp_quotes`, `erp_purchase_orders` totals, grand_total_base, `line_data` | currency, exchange_rate | quote, order, the invoice made from it | an open one becomes a foreign document at rate 1 [R] |
| 10 | `erp_order_costs`, `erp_order_profit` | the order's unit | Profitability, order profit | as the order [R]; the pass recomputed none of 504 [T] |
| 11 | `erp_product_costs` avg_cost, last_cost | none, base | profit, stock value, marketplace floor | relabelled; the next purchase is averaged with the old figure [R] |
| 12 | `erp_stock_moves` cost_total, unit_cost | none, base | average cost, stock moves | relabelled [R] |
| 13 | `erp_edoc_inbox` tax_base, total | currency | incoming e-documents | stays right; a missing code reads as the new base [R] |
| 14 | `erp_reconciliation_log.balance_base` | none, base | reconciliation letters | relabelled [R] |
| 15 | `erp_bank_statement_lines.amount` | the till's | bank matching | FX on right, off relabelled [R] |
| 16 | `erp_audit_log.amount` | currency | audit trail | stays right [R] |
| 17 | `erp_accountant_packages.summary` JSON | none, base | Accountant package | the kept text stays; a package made again is relabelled [R] |

## What does the ERP write wrong after a move?
- FX on, an open USD invoice of 51.15 (base figure 51.15) paid with 51.15 USD at 0.8: the settlement is 40.92 EUR and a false exchange difference of 10.23 EUR is posted (`erp_fx_post_difference()`) [T].
- FX off: the same invoice is closed by a receipt of 51.15 EUR into a till marked `USD` [T].
- An old base order invoiced after the move gets an invoice in EUR for its USD figure [T].
- A return of an old invoice copies its code and rate 1 (`includes/erp/returns.php`) [R].
- An unsent invoice in the old base is refused a new date as a foreign one (`erp_edoc_invoice_redate_allowed()`) [R].

Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/commerce/base-currency-amounts.md
