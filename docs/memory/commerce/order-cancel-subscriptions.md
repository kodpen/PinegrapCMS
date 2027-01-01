---
name: order-cancel-subscriptions
description: Cancelling the first order of a running subscription cancels the subscription too: the cancel window's switch, every caller's default, a move that could not be made, restore, the return screen
module: order_cancel_subscriptions
---

## What happens to the subscription when its first order is cancelled? (#18857)
- `process_order_cancellation()`'s seventh parameter `$cancel_subscriptions`: null (default) or true cancels every subscription with this `subscriptions.order_id` that is active, past_due or paused; false leaves them running and logs that. Owner decision: `workflow/decisions-made-product-315.md`.
- Before, the subscription stayed active and the card was charged a month later; nothing on the cancel said so.
- A renewal order starts no subscription (`subscriptions.order_id` is the first order's), so its cancel finds none. There is no part cancel of a shop order; only a marketplace drops lines, and its orders have no subscription. A part cancel added later narrows by `subscriptions.order_item_id`.

## How is it cancelled?
- `pg_order_subscriptions_cancel()` (`includes/fn/order_cancel_subscriptions.php`) makes the Subscriptions screen's move, `pg_subscription_store_move()`: same event, webhook, `subscription_cancelled` mail and stored card forgotten. The event names the customer, the staff member, or "Order cancelled." when nobody clicked.
- As on that screen the row keeps `next_charge_at` ("Runs until") and is never charged again.
- A payment service that does not answer only fails to forget the card: logged, both cancels stand.
- It runs after the order's guarded status write, once, before the payment is voided.

## What if a renewal is being charged at that moment?
- The move waits up to 10 seconds for the renewal's lock (`subscriptions-move-lock.md`). A renewal that ended and changed the status (active to past_due) is read again and cancelled; one still charging leaves the subscription running.
- The order's cancel stands all the same. The answer's `subscriptions['left']` names the row, the log gets "SUBSCRIPTION ACTION REQUIRED", and the order screen and the Orders list show a warning that links to the subscription.
- Lock order: the order's cancel lock first, the subscription's inside it. Nothing that holds a subscription's lock may cancel or restore an order.

## What does each caller do?
- The order screen's cancel window: the switch "Also cancel the subscription", on, with product and next charge; drawn only with a running subscription (`cancel_subscriptions_shown`, as the stock switch).
- No window, the default: a full refund on the order screen, `cancel_order.php` (customer, and the Orders list's row button), the bulk cancel, the Workspace, `job.php`'s unpaid transfers, a marketplace cancel.
- The Workspace has no switch: the card names the subscriptions that end, and after the press each one and any still charged (`workspace/change-order-state-card.md`).
- The API: `cancel_subscriptions` on `POST /orders/{id}`, false keeps them; a dry run lists them in `detail.subscriptions`.

## What do a restore and a return do?
- A restore never opens the subscription again: a card is not charged again without a person asking. Restore Order's question and notice say so.
- The return screen cancels nothing: it says the order's subscription is still running and links to it.
- Orders cancelled before are left as they are.

Tests: `tests/order_cancel_subscriptions_test.php`.

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/subscriptions-operator-screen.md, docs/memory/commerce/order-cancel-stock.md
