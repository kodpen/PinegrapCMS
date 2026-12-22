---
name: erp-credit-alerts-deductions-hunt
description: Bug hunt of the ERP credit limit, its bell notices (low stock, quotes, money received, Sold at a loss) and an order's profit deductions (2026-12-22, #17658): what was fixed, what read clean, what was left
---

## Which area was hunted?
- `includes/erp/credit.php`, `alerts.php`, `order_profit_deductions.php`, `order_profit.php`, their screens and the jobs `erp_stock_alert_job.php`, `erp_order_profit_job.php`, on a sandbox with a USD base, EUR invoices and a marketplace order in lira.

## What was fixed?
- The ERP Dashboard's "Over their credit limit" card and `GET /erp/dashboard` stopped at 100 accounts, count and sum; the Accounts list showed them all. `erp_credit_over_summary()` counts in the database.
- An order charged in another currency: `erp-order-profit-rates-revenue.md`.
- A marketplace return read without its sale made a cost below zero: `erp-order-profit-deductions.md`.
- "Sold at a loss" rang every day past 2,000 remembered products: `erp-order-profit-break-even-bell.md`.

## What read clean?
- Credit limit: reached exactly passes, a kurus over is refused; a cancelled invoice, a return, an advance and a cheque not yet due lower the balance it reads; a EUR invoice is weighed at its rate; empty and 0 are no limit; two invoices issued at once, one refused. The refusal stands on the form and the typed words stay.
- Every invoice typed, repeated ("Issued straight away") or issued through the API goes through `erp_invoice_issue()`; a repeat that is refused keeps its date and tries again.
- Low stock and quotes: told once, again after the stock rose and dropped; accepted, cancelled and expired quotes left out; the day bounds are the site's. Money received: a cancelled receipt rings nothing.
- The Profit card, the order list, Profitability and the API answer one figure.

## What was left?
- The bell's stored words keep the language they were written in: "Walk-in sale", the channel name "Web store", the reason an order was not invoiced (issue #17661).
- An invoice typed in the ERP does not count the account's on-account orders that wait for their invoice; the checkout does (`erp-credit-limit-and-on-account.md`).

Related: docs/memory/erp/erp-alerts.md, docs/memory/erp/erp-profitability-hunt.md
