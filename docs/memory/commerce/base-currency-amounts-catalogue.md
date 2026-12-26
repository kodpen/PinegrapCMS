---
name: base-currency-amounts-catalogue
description: Base currency count, the catalogue: product, variant, account, supplier and marketplace prices, bookings, offers, shipping rates, open carts; what a move does to each
module: ecommerce, supplier_feed, marketplace_pricing
---

## Which catalogue amounts are in the base currency?
Minor units, no currency beside them, unless said. Each is relabelled by a move ("$24.00" sells at "€24.00") unless the last column says otherwise. Marks: `base-currency-amounts.md`.

| # | Column | Written by → read by | Note |
|---|---|---|---|
| 1 | `products.price` | product form, import, API, feeds → shop, cart, feeds, marketplaces | [T] |
| 2 | `products.compare_at_price` | product form, import → reference price | [R] |
| 3 | `products.extra_shipping_cost` | product form → checkout shipping | [R] |
| 4 | `product_groups.variant_price_rules` JSON: base, deltas | variant sets → the variants' prices | multipliers are not money [R] |
| 5 | `erp_account_prices.price`, `price_fine` | Account prices → member's cart, invoice editor | [R] |
| 6 | `market_prices.price` | "Prices by market" → that market | in the market's currency: stays right [R] |
| 7 | `supplier_feeds.rules` JSON: fixed | Supplier feeds → feed price | in the feed's own `currency`: stays right [R] |
| 8 | `supplier_feed_items` buy_price, held_price | feed pull → price rule, stock plan, order profit | own `currency`: stays right [R] |
| 9 | `marketplace_price_rules` fixed, step | Prices of an account → channel price | step is money only when `step_unit` is amount; min_margin and grow_cap are percent [R] |
| 10 | `marketplace_price_state` own_price, own_floor, robot_price, lost_price | repricer, a listing's own price → price sent | [R] |
| 11 | `marketplace_price_state.buybox_price` | marketplace → repricer | the marketplace's figure, compared with base prices [R] |
| 12 | `marketplace_remote_products.price` | marketplace → product matching | the marketplace's figure [R] |
| 13 | `booking_services` price, deposit | Bookings settings → widget, deposit order | the deposit order takes this figure [R] |
| 14 | `offer_actions` the three *_amount columns | offer editor → cart | [T] |
| 15 | `offer_rules.required_subtotal` | offer editor → cart | [T] |
| 16 | `offers.upsell_trigger_subtotal` | offer editor → cart message | [R] |
| 17 | `offer_conditions` type `tiers`, text_value `min:percent,…` | offer editor → order discount | min is money inside a text [R] |
| 18 | `shipping_methods` base_rate, base_rate_2 to 4, primary_weight_rate, secondary_weight_rate, item_rate | shipping method form, API → checkout | [T] |
| 19 | `shipping_methods` base_rate_2_subtotal to base_rate_4_subtotal | the same → checkout | the order value a rate starts at ("free over") [R] |
| 20 | `shipping_rates.rate`; `zones` base_rate, item_rate, weight rates | rate table, zone form → checkout | [R] |
| 21 | `containers.cost` | container form → checkout shipping | [R] |
| 22 | open carts: `order_items.price`, `orders` totals with status incomplete | cart → checkout | a line is priced again from `products.price` when the cart is read; a donation and an offer's line keep their figure [R] |

## Which prices does a move change by itself?
- A supplier feed in another currency than the new base: its rate moved, so the general job works its products out again and writes `products.price` in the new base (`pg_supplier_feed_rates_note()`). The rest of the catalogue is not [R].
- A feed priced in the new base: the rebase skips that currency, so its products keep the old base's figure until the next pull [R].

## What do the marketplaces get?
- Trendyol refuses to send a price when the base is not TRY; Amazon, eBay, Etsy and TikTok Shop send `products.price` converted from the base's code, and refuse while `currency_rates` has no row for the new base [R].

Related: docs/memory/commerce/market-prices.md, docs/memory/commerce/supplier-feed-price-rule.md, docs/memory/commerce/base-currency-amounts.md
