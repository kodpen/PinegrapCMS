---
name: marketplace-falling-stock-in-error
description: Marketplaces, a product whose match reads "Not sent" (status error): falling stock still goes out without a price, a rise or a price change does not, and the match keeps its error
---

## Does a sold-out product stop selling on a marketplace while its match is in error?
- Architect (2026-12-24): yes. A refused price or stock line of an approved listing sets the match to `error`; the product stays on sale there, so when its stock falls below what the marketplace has, the lower stock still goes out. Reason: a price change limit must not make the shop sell a piece it no longer has.
- The line carries the stock alone, never a price: the price is mostly what was refused.
- Stock that rises, and a price change alone, are not sent until the operator puts the match right.

## What happens to the error meanwhile?
- It stays: state, message and time are as they were, also after the marketplace accepted the lower stock. An accepted stock says nothing about the price that was refused.

## How is "falls" known?
- The decision covers every fall; what is sent today is the sell-out, by stock 0 alone (`mp_stock_has_fallen()`, `connectors/base.php`): a tracked product whose `mp_product_row()` quantity is 0. Nothing keeps the stock the marketplace accepted last (the match has only `last_pushed`, a time; the queue row has no quantity), so a fall from 5 to 2 cannot be told from a rise. 0 is never a rise.
- Bundles and variants need nothing of their own: a bundle's stock is written on its product row by `pg_bundle_refresh()`, which queues the bundle.

## How does it go through the queue?
- `mp_enqueue()` writes a row for a match in error only when `mp_falling_stock_waits()` says so, so a price change or a rise leaves no row. `mp_sync_send_batch($account, $summary, true)` sends those rows first, in a batch of their own, with the account's `push_price` taken as off: every connector builds its line from that switch.
- The stock is read again at sending: a product back in stock is not sent and its row closes as done.
- The refused line can be the very one that carried the last sale. When it turns the match to `error` on an account that sends prices, `mp_sync_apply_results()` queues the product once more, on that account only.
- A second refusal closes its row with its own reason and ends there: only a new change of the product writes another row. A silence follows the queue's back-off and `mp_sync_revive()`.
- An account made active again sends the products that sold out meanwhile (`mp_matches_send_again()`).

## Which matches are left alone?
- One whose listing was never approved, one that is switched off (paused, or on a paused account), one on an account that sends no stock, and one with no listing on the other side.
- A listing is known to be there by `remote_id`. Marketplaces whose approvals are not read (n11, Etsy) may never write it: there an accepted line (`last_pushed` over 0) says it (`mp_falling_stock_sql()`).

## What does the operator see?
- Marketplace products > In this shop: under the reason of a refused match, a grey sentence says that only stock 0 is still sent, without a price, when the product sells out. "Send now" stays hidden for such a match.

## What did it fix, and what checks it?
- PR #19504. Symptom: a price refused for the marketplace's change limit stopped the stock too, and the marketplace went on selling a product whose last piece was gone.
- `tests/marketplace_last_pieces_test.php` (the `error_*` scenarios of `tests/helpers/marketplace_queue_scenarios.php`).

Related: docs/memory/commerce/last-pieces-channels-hunt.md, docs/memory/commerce/marketplace-outbound-layer.md
