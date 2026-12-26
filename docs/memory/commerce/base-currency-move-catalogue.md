---
name: base-currency-move-catalogue
description: Which catalogue amounts a base currency move converts (BC5a; owner poll 369, architect 2026-12-23): prices, shipping, offers, listings; supplier feeds, open carts, the price history
module: base_move_catalogue
---

## Which amounts are converted?
Rows as in the count, `base-currency-amounts-catalogue.md`; the rule is the owner's (`workflow/decisions-made-product-293.md`), the list the architect's.
- A product's price, compare price and extra shipping fee; the base and the differences of variant rules, not their multipliers.
- An account's own prices, both columns as one price (`price`, `price_fine`): a finer one keeps four decimals and never becomes 0; a currency without decimals gets whole units. A booking's fee and deposit.
- An offer's amounts and thresholds and the lower bounds in its tier text, not percentages.
- The fees of shipping methods, zones and tables and their "over this amount" thresholds; a package's cost.
- In a marketplace's price rules the fixed amount and a step that is an amount; a listing's own price and floor, the robot's price and the last lost one.

## What is not touched?
- What carries its own currency: market prices, the fixed amount of a supplier rule, a supplier's purchase figures.
- A marketplace's own figures: the buybox, the remote product's price.

## What do supplier feeds do?
- The recalculation a changed rate starts by itself waits until the move's catalogue part has ended. Then every feed, one in the new base too, is marked to be calculated again.
- Why: the two must never apply a rate to one product one after the other.

## What happens to an open cart?
- Nothing: a line is priced again when it is read. A line that keeps its own figure (a donation, an offer's line) is converted.

## What happens to the price history?
- No row is written and none is rewritten. A row with the old base's code is read at the move's rate instead of being skipped, so the lowest price of the last 30 days is not lost.
- Price endings are not tidied.

How it is done: `base-currency-move-catalogue-job.md`.

Related: docs/memory/commerce/base-currency-move-rules.md, docs/memory/commerce/base-currency-move-settings.md
