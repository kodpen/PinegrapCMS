---
name: rate-jumps-overnight-hunt
description: Bug hunt of a night in which the exchange rate jumps (2026-12-24): the rates job, a rate set by hand, open carts, orders and the ERP; what was fixed, what read clean, what is left
module: currency_rates, store_currencies
---

## Which rate does each place use when the rate jumps overnight?
- What is shown in a currency the shop does not charge in is today's store rate (`currencies.exchange_rate`). What is charged in another currency keeps the rate of its own day (`orders.charged_rate`), and an ERP document the rate of its date (`currency_rates`).

## What was fixed (PR #19331)?
- A clearly wrong fetched rate (100 times off) priced the whole shop: refused now.
- A rate typed by hand reached the shop but not the ERP, the marketplaces or the supplier feeds.
- Marketplace listings kept yesterday's converted price until something else touched them.
- No answer from the feeds for weeks raised no alert: the job counted as finished.
- Kept pages of a market showed yesterday's price while the cart charged today's.
- Edit Currency did not say that the next update replaces a typed rate.

## When is a fetched rate refused?
- When it is more than twice, or less than half, both the last fetched one (30 days back at most) and the store's own (`pg_currency_rate_plausible()`): nothing is written, the screen and the Site Log name the currency, it counts as failed. A real move of that size is typed by hand once (`tests/exchange_rates_wrong_rate_test.php`).

## What does a rate typed by hand change?
- `pg_store_currency_save()` writes today's `currency_rates` row, source `store`, notes the supplier feeds and sends the marketplace listings again. A later run that day writes its rate under today too (`pg_currency_rate_refresh_day()`), so shop and ERP keep one rate (`tests/exchange_rate_by_hand_test.php`).

## Which marketplace listings are sent again when a rate moves?
- `mp_pricing_requeue_rates()`, by the update or by hand: eBay, Amazon and TikTok Shop by the site's currency, Etsy and Merchant Center at any change. An account paused then is not marked (`tests/marketplace_pricing_rate_requeue_test.php`).

## What read clean?
- Followed on a sandbox, a euro shop week with rates 48, 50, 55 and 57.5: a purchase order's invoice takes the day's rate; the average cost, the exchange difference of a bill and a sale paid at another rate, a part and a full return at the invoice's rate, the statement and Profit and loss agree to the kuruş.
- Read in code: a renewal takes its own day's rate, a quote's invoice draft today's; repeating invoices and expenses, cheques and bank lines take the rate of their date.
- Express order works lines and shipping out again when it is sent; a market's order is sealed before the payment and a payment's return keeps that rate.

## What is left?
- A typed rate the updates may not replace: the switch "Keep my rate" (`currency-keep-my-rate.md`).
- On the classic checkout, shipping chosen before the change keeps its amount until the recipient's shipping is worked out again (read in code only).
