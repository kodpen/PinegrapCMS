---
name: new-product-options-prices-address
description: What a new product an assistant proposes may carry (options, prices by market, catalog name, Enabled), how it is held against its variant set, and why Enabled waits for a person
module: product_parts, variant_set_members
---

## Which fields may a new product carry?
- The ones a change to a product takes: options, compare-at price, prices by market and the catalog name too, on a single card, on a row of a bulk create and in an assistant job's new product (`product_new`, which also keeps Enabled, Inventory Tracking, Backorder and Notes).
- They are asked of `ws_pr_check()` (`product_reach.php`) with no record, the function an update asks, and written by `ws_pr_write()` once the row exists. A refused field refuses the whole card and nothing is written.

## How is a new product held against its variant set?
- `group_ids` that name a variant set (display type select) hold the new product against every set: one option of each attribute the set varies on, and no other variant with the same options. The API's `POST /products` asks the same functions (`variant_set_members.php`).
- Asked even when the card names no option: a product with none could never be picked in the set.
- `/create product` has no input for options, so a variant set chosen there is refused with the set and the missing attributes named; make the variant on its set's screen or have the assistant propose it.
- The rows of one bulk card are held against each other too, on options in a shared set and on the catalog name.

## When does a new product go on sale?
- A job may ask for Enabled (`enabled`), but a job never puts a product on sale without a person's Apply. No switch of the box or of the site lifts that wait. The card says the product goes on sale when it is applied.
- The gate reads `ws_assist_rn_on_sale()`: the box's Apply becomes Propose, a talk's leave and an agent's tier do not cover it, the end of a decision time refuses it. The `product` kind asks every time too: `sale-flags-ask-a-person.md`.
- The named deciders' approval is a person's (`ws_assist_deciding()` is `person` while it is written), so it also passes with an instruction check not met; before, such a change could never be applied.

## Can the new product be undone?
- As before: one applied by an agent's tier or a job goes to the recycle bin while all its fields are reversible (options and catalog name are). With money, stock or `group_ids` on the card there is no Undo; the product is deleted on its screen.
