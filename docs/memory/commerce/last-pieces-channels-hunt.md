---
name: last-pieces-channels-hunt
description: Bug hunt of the last pieces sold on the site and several marketplaces at once - silent marketplace, long outage, late answers, paused account; what read clean, what is left
---

All in the stock and price queue (`includes/api/outbound/sync.php`), PR #19099.

## Why does one marketplace that does not answer not hold up the others?
- The job has one time budget for all accounts. `mp_sync_run()` asks the accounts that answer first and the silent ones after them (`mp_sync_silent_accounts()`: last failure newer than last success, or rows being retried with an error); silent accounts take turns for orders, the longest unasked first.
- Before, the rows of the silent account were the oldest, so they used the budget on every pass: the others kept old stock and their orders were not read.

## What happens to a stock change when the outage outlasts six tries?
- `mp_sync_revive()` puts the product's last failed `stock_price` row back to waiting as soon as the account has answered again, else once an hour. `attempts` starts again at 0 once a batch is accepted, so failed sends do not use up the tries of reading its result.
- Before, the row was given up for good and the marketplace kept selling the old figure until the product's next change.

## What does a late answer to an older batch do?
- A refusal does not touch the mapping when a newer row of the product was sent or done (`mp_sync_verdict_is_current()`). Before, it set the mapping to `error` and the sell-out to 0 was never sent.
- An older batch that finishes a minute or more after the newer one may have written its older figure over it: `mp_sync_send_over_older()` queues the product once more.

## Does an account with nothing to send end the push?
- No. When an account's rows cannot be sent, `mp_sync_push()` leaves that account out and goes on with the next. Before, it returned and the others waited for the next pass.

## What does an account get when it is switched on again?
- A paused account gets no queue rows. Saving it as active, or switching "push stock" or "push price" on, queues its active matches that were sent before (`mp_matches_send_again()`, `includes/api/outbound/product_matches.php`) and the screen says how many. Before, stock sold during the pause stayed on sale there.

## What read clean?
- Every writer of stock calls `pg_marketplace_product_changed()`; stock stops at 0; a disabled, sold-out or binned product is sent as 0; a cancel gives back what its line took, once; bundles follow their components. A held cart is on purpose not taken off the marketplaces' figure. There is no safety stock setting.

## What is left?
- A refused price or stock line of an approved listing sets the match to `error`: later stock is not sent until someone acts on it, except 0, which still goes out (`marketplace-falling-stock-in-error.md`).
- "Send now" while a batch is going out counts the row in flight as waiting and queues nothing.

Tests: `tests/marketplace_last_pieces_test.php` (queue run in SQLite by `tests/helpers/marketplace_queue_run.php`).

Related: docs/memory/commerce/marketplace-outbound-layer.md, docs/memory/commerce/marketplace-sync-queue-lease.md, docs/memory/commerce/order-stock-taken.md
