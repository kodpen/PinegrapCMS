---
name: base-currency-amounts-past-shop
description: Base currency count, past records of the shop: orders, lines, refunds, returns, commissions, subscriptions, rate and price history, visitor and customer figures
module: order_currency, subscriptions
---

## Which past records of the shop hold an amount?
Order unit = `orders.charged_currency`, `''` read as the base. Minor units unless said. Marks: `base-currency-amounts.md`.

| # | Column | Own code or rate | Written by → read by | After a move |
|---|---|---|---|---|
| 1 | `orders` total, subtotal, tax, shipping, discount, surcharge, commission, refunded_amount, gift_card_* , installment_charges | charged_currency; `''` for base | checkout → every order screen, export, API, report | relabelled [T] |
| 2 | `orders.charged_rate` | the rate, to the old base | checkout, renewals → `pg_order_base_sql()` | old-base units added as new [T] |
| 3 | `order_items` price, tax, tax_total, shipping | the order's | checkout → as 1 | as 1 [T] |
| 4 | `ship_tos` shipping_cost, original_shipping_cost | the order's | checkout → order screens | as 1 [T] |
| 5 | `order_item_components.unit_cost` | none, base | order completion → cost of a bundle | converted by the move; `unit_price` as 3 |
| 6 | `order_refunds.amount_cents` | the order's | refunds → order, returns, referral | as 1 [T] |
| 7 | `order_returns.refund_amount` | the order's | View Return → returns, API | as 1 [T] |
| 8 | `applied_gift_cards.amount` | the order's | checkout → card, order, refund as credit | as 1 [T] |
| 9 | `applied_gift_cards` old_balance, new_balance | none, base | checkout → card history | relabelled [R] |
| 10 | `commissions.amount` | none, base | completion, referral → Commissions, My Account | relabelled [T] |
| 11 | `recurring_commission_profiles.amount` | none, base | completion → next commissions | new ones at the old figure [R] |
| 12 | `subscriptions.amount` | `currency`, filled | checkout → Subscriptions, renewal | stays right [T] |
| 13 | `subscription_events.amount` | the subscription's | renewal → history | stays right [R] |
| 14 | `cart_recovery_touch.completed_total` | the order's | completion → Recovered carts | as 1 and 2 [R] |
| 15 | `product_price_history.price` | `currency`, filled | price writes → reference price | old rows skipped, reference unknown until new rows [R]; a new row is EUR [T] |
| 16 | `currency_rates.rate` | `base_code`, filled | rate refresh → `pg_currency_rate()` | rows stay under the old base; read from there after a move |
| 17 | `visitors.order_total` | none, base | completion → Visitor Report | relabelled [R] |
| 18 | `visitor_stats_daily.order_total` | none, base | visitor rollup → Visitors | relabelled; old and new days added [R] |
| 19 | `customer_rhythm` avg_order, expected_value | none, base | nightly pass → Customers Report, Rhythm | relabelled; the pass repeats it from 1 [R] |
| 20 | `config_text` `customer_values` | `unit` in the JSON | nightly pass → Customers Report | still `USD` in the JSON, printed € [T] |
| 21 | `marketplace_price_log` old_price, new_price, floor, buybox_price | `currency`, filled | repricer → Price log | stays right [R] |
| 22 | `ad_conversion_events.detail` JSON | currency inside | completion → ad services | stays right [R] |
| 23 | `iyzipay_3ds_state` *_cents | none | checkout → 3-D return | a payment under way returns in the new base [R] |
| 24 | text copies: `notifications.order_total`, `order_documents.html`, `log`, `audit_log`, `record_revisions` | symbol in the text or none | their events → lists | text stays; a restored revision writes an old price [R] |

## What follows from rows 1 and 12 together?
- A subscription of a base order keeps `USD` and is charged in it. Its renewal order copies the first order's empty `charged_currency`, so it reads as the new base (`pg_subscription_renewal_currency_columns()`) [R].

Related: docs/memory/commerce/base-currency-amounts.md, docs/memory/commerce/base-currency-amounts-tried.md
