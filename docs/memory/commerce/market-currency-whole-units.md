---
name: market-currency-whole-units
description: A cart in a currency without decimals (JPY, KRW, ...) rounds every amount of the order total to whole units; storage stays in hundredths
module: order_currency, market_cart
---

## Which currencies have no decimals?
- `pg_currency_decimals()` (`includes/fn/order_currency.php`, ISO 4217): 0 for BIF, CLP, DJF, GNF, ISK, JPY, KMF, KRW, PYG, RWF, UGX, VND, VUV, XAF, XOF, XPF; 2 for every other code. The payment drivers keep their own lists for how they write an amount to their API.
- `pg_currency_minor_step()` gives the unit in stored hundredths (100 or 1); `pg_round_to_step()` rounds half away from zero on the remainder.
- Amounts are stored in hundredths for every currency; no schema change.
- ISK joined the list in the 2026-12-16 hunt: an Icelandic króna market (the ECB feed offers ISK) priced its cart in aurar, which Stripe rounds away when it charges (`stripe-driver-hunt.md`), so the charge and `orders.total` disagreed.

## Which cart is rounded?
- Every cart, by the currency it is in: `pg_market_cart_state_for()` sets `step`, read by `pg_market_cart_step()` / `pg_order_money_step($order_id)`. A market in the base currency and a cart in no market count in the shop's own currency: whole units in a yen shop, hundredths in a dollar, euro or lira one (`own-currency-whole-units.md`).

## Where is it rounded?
- At the place each amount is made, never in the drivers: converted amounts (`pg_market_cart_amount_for()`: shipping rates, offer amounts, ladder rungs, member prices), a price under the rule "none" and a fixed market price (`pg_market_price_minor(..., $step)`, `pg_market_cart_price()`), a typed donation (`pg_market_cart_typed_minor()`).
- Tax: `pg_tax_by_rate($lines, $step)` rounds each rate group's tax to whole units and shares it out in whole units (per line as before, no new country rule); `pg_order_line_taxes()`, `pg_order_charged_tax()`, the cart widget's estimate and the express order totals pass the step.
- Percentages: an order discount (`pg_offer_order_discount_value()`), a gift's price (`pg_offer_gift_price()`), a line's or a shipping percentage (`pg_market_cart_round(pg_percent_off(...))`), the card surcharge (submit_order, the preview pages, the express order widget and its script's `MONEY_STEP`).
- A discount spread over a line's units (the cheapest item, a gift from a paid line: `offer-discounted-units.md`) rounds the unit price down to a whole unit.
- Gift cards and store credit (`pg_gift_card_applied_discount(..., $step)`) are taken down to whole units: a card never pays more than it holds.
- `pg_order_charges_reachable()` leaves the shipping and surcharge as they are at step 100: lowering by a hundredth would make a fraction.
- The catalog prints the same whole unit (`pg_market_visitor_step()`), and so does a market product feed (`pg_product_feed_market_for()` `step`).

## What about saved orders?
- Stored orders are not rewritten. Markets ship with 2026.11.0, so no released site holds an older fractional market cart; an open cart is worked again by its own passes (price refresh, shipping, offers), and a total a driver cannot take is still refused, never charged.
- Architect (2026-12-05): rounding is in the cart (option A), not in the drivers; the markets rule keeps an order in the currency it is charged in, with its exact figures.

## Tests?
- `tests/currency_step_test.php`.
