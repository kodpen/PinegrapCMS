---
name: new-product-options-prices-address
description: What a new product an assistant proposes may carry (options, prices by market, catalog name, On sale), how it is held against its variant set, and why On sale waits for a person
module: product_parts, variant_set_members
---

## Which fields may a new product carry?
- The ones a change to a product takes: options, compare-at price, prices by market and the catalog name too, on a single card, on a row of a bulk create and in an assistant job's new product (`product_new`, which also keeps On sale, Track Inventory, Backorder and Notes).
- They are asked of `ws_pr_check()` (`product_reach.php`) with no record, the function an update asks, and written by `ws_pr_write()` once the row exists. A refused field refuses the whole card and nothing is written.

## How is a new product held against its variant set?
- `group_ids` that name a variant set (display type select) hold the new product against every set: one option of each attribute the set varies on, and no other variant with the same options. The API's `POST /products` asks the same functions (`variant_set_members.php`).
- Asked even when the card names no option: a product with none could never be picked in the set.
- The rows of one bulk card are held against each other too, on options in a shared set and on the catalog name.

## When does a new product go on sale?
- A job may ask for On sale (`enabled`), but a job never puts a product on sale without a person's Apply. No switch of the box or of the site lifts that wait. The card says the product goes on sale when it is applied.
