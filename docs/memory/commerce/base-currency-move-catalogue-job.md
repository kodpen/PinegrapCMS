---
name: base-currency-move-catalogue-job
description: The catalogue's part of the base currency move (BC5a, #18707): the copy that tells an old amount from one saved meanwhile, texts with amounts, feeds, price history, requests under way, what is open
module: base_move_catalogue
---

## How does the job know that an amount is still in the old base?
- When the move is opened, before the new base is written, `pg_base_move_catalogue_start()` copies the catalogue's amounts into `config_text` rows (`base_currency_move_catalogue_<number>`). An amount is converted only while it is what the copy says; another one was saved since and stays. A row that is not in the copy was made since.
- Value by value, not row by row: a form posts every amount of its row back, so a saved row's date says nothing of the amounts nobody touched (a new name moves `products.timestamp` too).
- The tables and columns are one list, `pg_base_move_catalogue_tables()`; a new column with an amount of the base is added there. An offer's ladder is found by its offer, as every save writes `offer_conditions` anew.
- An amount its column cannot keep at the rate refuses the move at the opening and names the place.
- The copy goes when the part ends, or when the move is given up.

## What of an amount inside a text?
- `offer_conditions.text_value` (`pg_base_move_catalogue_tiers()`): the lower bounds, not the percentages. `product_groups.variant_price_rules` (`pg_base_move_catalogue_variants()`): the base and an option's `amount`, not `factor` and `percent`.
- A text that does not read stays whole and is counted in the Site Log line.
- A marketplace rule's step only while `step_unit` is an amount. `robot_price` and `lost_price` of a listing go with its own price and floor.

## What of a price saved by a request that began before the change?
- An import may run for minutes. `pg_price_history_record()` converts what such a request has just saved (`pg_base_move_catalogue_settle()`); a price written between the opening and the change is found by the job in the history, whose row names the old base.

## What waits for the part?
- `pg_base_move_catalogue_waits()`: a supplier feed's recalculation and the hourly offer prices of the price history. A feed's own pull does not wait: it writes a price of the new base.
- At the end every feed that is on is noted for a recalculation (`pg_supplier_feed_rates_note_all()`), summed bundles are worked out, every marketplace account's listings are queued, stored pages are made old, the search index and the product feeds are due at once.

## How is the price history read?
- `pg_price_history_rebased()`: a row of the last move's old base at its rate, only while the base is still that move's new one. Used by the reference price, the recorder (a carried price writes no row), a marketplace's channel rows and the sales watch.

## What is left open?
- An amount typed anew as the same number while the job runs (24.00 dollars saved as 24.00 euros) reads as untouched and is converted.
- A form opened before its row was converted and saved after posts the old number back.
- A compare-at price or a shipping fee saved by a request begun before the change stays in the old base.
- Until the part ends the shop sells at the old figures, and a marketplace send carries them.
- A cart with a payment started keeps its donation line in the old base; when its visitor comes back and the cart loses its code, that line is not converted yet.

## How was it tried?
- 12,000 products and 13,000 other rows, InnoDB and MyISAM, rates 0.8, 41.375, 0.02417, two runs at once killed 16 to 20 times, about 1,500 prices saved by a request of each base meanwhile: every amount once. 100,000 products: 0.3 s at the opening, 14 s of work (2026-12-23, sandbox).

Tests: `tests/base_move_catalogue_test.php`.

Related: docs/memory/commerce/base-currency-move-catalogue.md, docs/memory/commerce/base-currency-move-parts.md, docs/memory/commerce/base-currency-move-job.md
