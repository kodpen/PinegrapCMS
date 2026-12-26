---
name: designer-blocks-turkish-prices
description: Prices of the ready blocks in Turkish: the marketplace basket and spotlight in lira, sums that must add up, which price keys several blocks share
---

## Why does a price in Turkish not follow one rate?
- A ready block's price is a translation key (`_sdT('$34')`), so its Turkish is a text of its own. A key without a lira value stays in dollars, and a block that reads both kinds mixes currencies. That was so in "Marketplace: One Cart" and "Marketplace: Maker Spotlight".

## What must hold when one is changed?
- The basket adds up in Turkish too: ₺1.100 + ₺2.000 + ₺750 = ₺3.850, with ₺220 delivery ₺4.070. A changed price is changed with its sum.
- "$65" (bakery, the salon template), "$6" (ferry) and "$58" (ski resort) are read by other blocks as well: fit the basket to them, not the other way round.
- "$34", "$42", "$24", "$123" and "$129" are read by the marketplace blocks alone.

Test: `tests/designer_blocks_market_test.php` adds the basket up in Turkish and refuses a dollar sign in both blocks.

Related: docs/memory/designer/designer-blocks-market.md
