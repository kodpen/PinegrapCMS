---
name: base-currency-move-catalogue-job
description: The catalogue's part of the base currency move (BC5a, #18707): order of the parts, texts with amounts, open carts, what waits (marketplaces, feeds, Mailchimp), price history, what is open
module: base_move_catalogue
---

## How is it done?
- The tables and columns are one list, `pg_base_move_catalogue_tables()`; a new column with an amount of the base is added there. An old amount is told by the copy (`base-currency-move-copy.md`).
- An amount its column cannot keep at the rate refuses the move at the opening and names the place.

## It runs before orders and ERP: what of theirs does it need?
- Which carts have a payment started: asked by the condition the orders' part marks them by (`pg_base_move_orders_paying_sql()`); their lines stay in the old base. When the visitor comes back and the cart loses the old code, `pg_market_cart_point()` converts its donation lines (`pg_base_move_catalogue_cart()`).
- Until this part is through a cart gets no note of the base it was priced in (`base-currency-move-priced-before.md`), so its next reading prices it again.
- A marketplace's price floor and the sales watch read product costs, which `erp` converts: both wait for `erp` too.

## What of an amount inside a text?
- `offer_conditions.text_value` (`pg_base_move_catalogue_tiers()`): the lower bounds, not the percentages. `product_groups.variant_price_rules` (`pg_base_move_catalogue_variants()`): the base and an option's `amount`, not `factor` and `percent`.
- A text that does not read stays whole and is counted in the Site Log line.
- A marketplace rule's step only while `step_unit` is an amount.

## What of a price saved by a request that began before the change?
- An import may run for minutes. `pg_price_history_record()` converts what such a request has just saved (`pg_base_move_catalogue_settle()`); a price written between the opening and the change is found by the job in the history, whose row names the old base.

## What waits, and what follows at the end?
- `pg_base_move_waits()`: product feeds (the files built before are served), Mailchimp's products and orders, a Paraşüt card's price, a supplier feed's recalculation, the hourly offer prices of the price history. Until `erp`: the marketplace queue, the buybox robot, the sales watch's price check, which can switch a product off.
- A supplier feed's own pull does not wait: it writes a price of the new base.
- At the end every feed that is on is noted for a recalculation (`pg_supplier_feed_rates_note_all()`), summed sets are worked out in the new base (their history row too, so it is not converted again), every marketplace account's listings are queued, stored pages are made old, the search index and the product feeds are due at once.

## How is the price history read?
- `pg_price_history_rebased()`: a row of the last move's old base at its rate, only while the base is still that move's new one. Used by the reference price, the recorder (a carried price writes no row), a marketplace's channel rows and the sales watch.

## What is left open?
- A compare-at price or a shipping fee saved by a request begun before the change stays in the old base.
- Until the part ends no new sale is taken (`base-currency-move-sale-places.md`). The external API and webhooks give the figures as they are.

## How was it tried?
- 12,000 products and 13,000 other rows, InnoDB and MyISAM, rates 0.8, 41.375, 0.02417, two runs at once killed 16 to 20 times, about 1,400 prices saved by a request of each base meanwhile: every amount once. 50,000 products and 100,000 other amounts: 20 s of work (2026-12-23, sandbox).

Tests: `tests/base_move_catalogue_test.php`.

Related: docs/memory/commerce/base-currency-move-catalogue.md, docs/memory/commerce/base-currency-move-copy.md, docs/memory/commerce/base-currency-move-parts.md
