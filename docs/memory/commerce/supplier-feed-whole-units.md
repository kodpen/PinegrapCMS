---
name: supplier-feed-whole-units
description: A supplier feed's selling price in a shop whose currency has no decimals (JPY, KRW, CLP): whole, rounded once, never under the floor; the buy price keeps its fraction
module: supplier_feed, supplier_feed_choice, supplier_feed_screen
---

## What does a feed's price come to in a yen shop?
- A whole amount: 1,999 yen with a margin of 10% sells at 2,199. Before PR #20331 it went on sale at 2,198.90, and ,90 as Rounding ended a yen price in ,90.
- `pg_supplier_feed_price_parts()` takes the shop's smallest unit as `$step` (`pg_shop_money_step()`, handed on as `step` by `pg_supplier_feed_context()`): 100 for yen, won and Chilean peso, 1 for every other currency, dinars included, whose prices did not change by a cent.
- One function for the pull, the drafts, the reprice after a rate change and the test pull, so they say the same amount.

## How is it rounded?
- Once, on the exact figure, half up: 100.4996 is 100, not 101 by way of 100.50.
- Never under the floor: a price below the minimum margin is the floor rounded up. Never 0: a price below half a yen is 1.
- A shop with cents and Rounding "Whole" still settles the hundredths first, as before: its figures were kept on purpose.

## The buy price?
- It is a cost: 1,218.50 yen in a feed is kept, shown and counted so, and so is a price net of VAT. Only the selling price is whole. The same holds for a euro feed of a yen shop and a yen feed of a euro shop.

## Products priced before?
- The next pull writes the whole price. No step rewrites them.
- A reprice finds the rule by the price it gave at the old rate: `pg_supplier_feed_reprice()` looks for the whole price and for the one with its fraction.

## What does the feed's screen show?
- Rounding: None, Whole, ,90 and ,99 all give the same whole price in such a shop, so a line says that prices are rounded to whole amounts. The saved choice is posted as it is and counts again if the shop moves to a currency with decimals.
- Fixed amount is in the feed's currency: a yen feed refuses a new fraction by name (`typed-whole-amounts.md`), a stored one may stay while the feed's currency does; a euro feed of a yen shop takes cents.
- The box never shows three decimals: outside the dinars "1.250" is read as 1250 ([[three-decimal-typed-doors]]).

Tests: `tests/supplier_feed_whole_units_test.php`.

Related: docs/memory/commerce/supplier-feed-price-rule.md, docs/memory/commerce/own-currency-whole-units.md
