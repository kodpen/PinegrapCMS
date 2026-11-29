---
name: markets-overview
description: Markets and an order's charged currency, the map: Markets screen, prices, cart, payments, invoice and feed in the buyer's currency; the binding rules and what is not built
module: markets, markets_site, market_cart, order_currency
---

## What is the feature?
- A market is a set of countries with a currency and a rounding rule (Commerce, Markets screen). Its visitors are priced, charged and invoiced in its currency.
- Owner (2026-11-27, poll 246, `workflow/decisions-made-product-117.md`): markets, a price a country, the charge in the buyer's currency. Its tables and columns: owner (2026-11-27, poll 251, `workflow/decisions-made-schema-54.md`).
- A site with no enabled market row is exactly as before: base charge, the currency picker for display only, empty new columns.

## Which rules bind it?
- Architect (2026-11-27): an order is kept in the currency it is charged in, with the rate to base beside it (`orders.charged_currency`, `charged_rate`). Not base totals with a charged total beside them: a cart worked in base cannot give the buyer exact figures, nor a refund its exact amount.
- Architect (2026-11-27): no stored total is rewritten; an order without a charged currency is in base. Sums read base through `pg_order_base_sql()`, screens print through `pg_order_money()`.
- Architect (2026-11-27): the market is chosen by the visitor's country, the visitor may change it in a country list, and it decides the currency: the currency picker is hidden on a site with markets.
- Architect (2026-11-27): a price in a market is its fixed price for the product, else the base price at the day's rate rounded by the market's rule. Shipping rates, offer amounts and minimum orders are converted at the cart's rate, never rounded by the rule.
- Architect (2026-11-27): gift cards, store credit and account prices stay in base and are spent at the order's rate.
- Architect (2026-11-27): drivers charge the order's currency in the order Stripe, PayPal, PayTR, iyzico; iyzico's protected currency gives way to the order's own; a legacy gateway is not offered to a market's order.
- An amount charged is never worked out again from today's rate.

## Which file holds what?
- The two order columns, the base sum, the rate and the money function: `order-charged-currency.md`. How each order screen, e-mail, list, report and the API print it: `order-currency-screens.md`.
- The `markets` and `market_countries` tables, `orders.market_id`, the rounding codes and the Markets screen: `markets.md`.
- The visitor's market, the country list, the printed price and the page cache: `market-site-prices.md`.
- The cart in the market's currency, its conversions and the sealed rate: `market-cart.md`.
- Fixed prices (`market_prices`), the "Prices by market" card, the import and export: `market-prices.md`; no currency change over them: `market-currency-change.md`.
- Stripe and the methods a market's order is offered: `market-payment-methods.md`; PayPal, PayTR and iyzico: `market-payment-gateways.md`.
- The ERP invoice at the order's rate: `erp/erp-order-invoice-currency.md`; a product feed priced in a market: `market-product-feed.md`.
- The census of the code before markets: git history of `plans/markets-price-lists-census*.md`.

## What is not built yet?
- Gift cards and store credit are not yet spent at the order's rate: a base balance is taken as units of the cart's currency; On Account compares with base limits (`market-cart.md`).
- A contact group's minimum order is not converted.
- Printed catalog prices do not show a market's fixed price, only the converted one; the cart charges the fixed one (`market-prices.md`).
- Product prices inside a cart page outside its lines (upsell, quick-add) are base figures printed in the cart's currency.
- A marketplace is sent the base price converted (`marketplace-ebay.md`), not a market's price.

## How is a new part added?
- Read the order's currency with `pg_order_amount_currency()` and its market with `pg_market_cart()`, never the visitor; convert at the order's rate with `round()`; print through `pg_order_money()`; sum through `pg_order_base_sql()`.
