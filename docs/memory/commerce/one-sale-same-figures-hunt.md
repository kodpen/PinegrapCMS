---
name: one-sale-same-figures-hunt
description: Bug hunt (2026-12-22, PR #17981): one sale's count, total, tax, refund and profit read in every report, screen, export and API answer; what was fixed, what differs on purpose, what was not tried
module: customer_values
---

## What was the area?
- Eleven orders of known sums on a sandbox: plain; discount, gift card, shipping and surcharge; tax-exempt; charged in euro; refunded in part; cancelled; unpaid bank transfer; marketplace; renewal; counter sale; one of the day before. Written as rows, not through the checkout.
- Their sums were read in each place below and compared, before and after their invoices and one return.

## What did it fix?
- Customers Report, customer rhythm and Lead sources revenue: a web order charged in another currency counted as base units; now at its rate (`pg_customer_value_order_base()`).
- Profit and loss with uninvoiced orders, and the VAT report's note: a refund did not come off, so the profit was above Profitability's and fell once the order was invoiced and returned (`erp_profit_order_refunded()`, in SQL `erp_profit_order_left_sql()`; the tax loses the same share).
- "Total spent" of the contact group rule, the assistant's customer search and Mailchimp: refunds did not come off (`pg_customer_value_order_amount_sql()`). A group on Total spent may lose members at its next refresh.
- Best sellers, Edit Product's Performance revenue and a goal on one product group: a recurring line that starts after the order's day counted as revenue though nothing was charged (`pg_order_line_charged_sql()`). Units sold still count it.
- First dashboard, Activity and Orders cards: a euro order and cart printed under the base symbol (`pg_order_total_html()`).
- Paraşüt order export: DÖVİZ CİNSİ and DÖVİZ KURU stayed empty, which Paraşüt reads as lira. On a lira store USD, EUR and GBP orders name both; any other goes in base at its rate (`pg_order_parasut_currency()`).

## What agreed?
- Ecommerce Summary, Sales map, Pipeline, revenue goal, Orders strip, Order Report by day and its Grand Total: the same count and total for the same days.
- The invoices' totals, discount shares and base amounts, the VAT by rate after a return, the accounts' balances, Profitability, the e-invoice threshold's gross sales.
- `GET /reports/sales` sums the Order Report's columns (read in the code).

## What differs on purpose?
- "Orders today", the greeting, the sign-in chip and the Orders goal count every order but carts, cancelled ones too, as the list they open (`ui/dashboard-card-figures.md`); revenue, average and Ecommerce Summary count complete and exported ones.
- The Order Report, the summary cards and `GET /reports/sales` give the total as charged: a refund on a complete order stays in. The API's details say so, and the orders list and the Order Report print how much of the total was refunded.
- The Customers Report is less refunds and goods credited on a return invoice (`customer-value-summary.md`); Profit and Profitability are without tax, gift card part included; the threshold leaves counter sales out of "over the internet".
- Best sellers and Performance revenue are the lines' prices, before the order discount, tax and refunds.
- The One-Stop Shop Report leaves refunds out by rule (`tax-oss-report.md`).

## What was left?
- #17984: the Orders CSV's `currency_code` is the currency the visitor saw. #17985: the Workspace customer card prints a market's order with the base symbol. Both files were held by open PRs.
- Not tried: a sale placed through the checkout, tax-inclusive prices, the cash and bank movements of a receipt, printed lists, the digest's text, flows that count sales, affiliate and offer screens beyond their queries.

Related: docs/memory/commerce/order-currency-base-sums.md, docs/memory/erp/erp-profit-report.md, docs/memory/commerce/customer-value-summary.md
