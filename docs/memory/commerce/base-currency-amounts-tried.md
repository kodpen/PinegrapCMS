---
name: base-currency-amounts-tried
description: Sandbox trial of a changed base currency (2026-12-23), USD to EUR at 0.8: what orders, returns, cards, ERP screens, reports, export and API printed before and after
module: store_currencies, order_currency
---

## How was it tried?
- `tools/setup_sandbox.sh` (base USD) and `tools/showcase/seed.php` (560 orders, 76 invoices, 16 expenses); then EUR at 0.8, TRY at 40, a TRY market. Added by SQL, not by a checkout: a market order, a return with its refund, a gift card, a subscription, a commission. ERP foreign currency was switched on.
- EUR made the base on Edit Currency; 33 panel screens, the orders export and 21 API answers read before and after.

## What did the currencies hold after the save?
- EUR 1, USD 1.25, TRY 50. `currency_rates` kept its rows under `base_code` USD; none for EUR.

## What did each screen print?
| Screen or answer | Before | After |
|---|---|---|
| View Order, Print Order, base order | $62.90, refunded $10.00 | €62.90, €10.00 |
| View Order, market order | ₺2,516.00 | ₺2,516.00; its invoice's base figure $62.90 is €62.90 |
| Orders list, total of the filter | $20,873.02 | €20,873.02, the market order in it at the old rate (€62.90; 2,516 TRY at the new rate is €50.32) |
| Order Report, Customers Report, dashboard | $ | the same figures in € |
| VAT for EU sales (OSS) | converted at 1.25: 481.68 EUR | 602.10 EUR, not converted |
| Orders export, `currency_code` | USD, 62.90 | EUR, 62.90 |
| API `GET /orders/{id}` | `"currency": "USD"` | `"EUR"`, the same totals |
| API gift cards, returns, commissions, products | no currency named | the same answer |
| API reports of the ERP | `"USD"` | `"EUR"`, the same figures |
| Gift Cards, active balance | $75.00 | €75.00 |
| View Return, line price | $24.00 | €24.00 |
| Subscriptions, API subscription | USD 79.95 | USD 79.95 |
| Commissions, payable | $12.34 | €12.34 |
| ERP invoice of the base order | $62.90 | $62.90, and new lines: Total in EUR €62.90, Exchange Rate 1.0000 |
| ERP account | balance $62.90, limit $1,000.00 | €62.90, €1,000.00, and a second balance of $0.00 |
| ERP Aging, Profit, VAT Report, Expenses | $ | the same figures in € |
| Cash and Bank, total | $34,945.36 | €0.00 |
| Cash Flow, opening and closing | $27,425.41, $34,945.36 | €14,025.41, €21,545.36 |
| Products, Shipping Methods, Offers | $ | the same figures in € |

## What did new writes do after the move?
- A new TRY order takes 0.02, a new USD order 0.8 (`pg_order_charged_for()`), from today's `currencies` rate; for a day 30 days back also today's, as `currency_rates` has no row for the new base.
- The refund currency of the base order (`pg_order_amount_currency()`) is EUR.
- Receipts and invoices: the ERP file's last part (`base-currency-amounts-past-erp.md`).
- A changed product price wrote a history row in EUR.
- The base order given `charged_currency` USD and `charged_rate` 0.8 by hand reads as USD and counts €50.32.

## What stayed as it was in the stores of figures?
- `customer_values` kept `"unit":"USD"` until its next pass, while the Customers Report printed its figures in €. `erp_order_profit`: the pass found nothing to compute again.

Related: docs/memory/commerce/base-currency-amounts.md, docs/memory/workflow/sandbox-and-environment.md
