---
name: cancelled-order-restored-hunt
description: Bug hunt of a cancelled order taken back with Restore Order (2026-12-31, PR #23932): what the cancel took and the restore gives back on every path, what was fixed, read clean and left
module: ecommerce, stock_sales, store_credit_points, order_refund_rights
---

## What was tried?
- On a sandbox: an order of stock, a pre-order, event places with tickets, a sold gift card, membership days, folder access with and without days, reward points, a commission, a gift card spent, a subscription and a booking, cancelled and restored up to three times. The restore was asked from View Order, the Workspace's write and `POST /orders/{id}`.

## What was fixed? (PR #23932)
- Goods that came in while a pre-order, a back order or an oversold order was cancelled stayed on sale after its restore, and the order waited for the next delivery. Now it takes them (`pg_order_stock_take_arrived()`, `arrived-goods-waiting-orders.md`).
- A refund by lines with an unclear answer, settled as gone while the order was cancelled, notes its lines and takes nothing. The restore then gave the points of those units back (`order-cancel-points.md`) and made their gift cards valid (`order-cancel-gift-cards.md`).

## What was clean when tried?
- The figures after the second and third cancel are those of the first, but for one closed points record a round in `order_refunds`.
- A part refunded by lines before the cancel: a restore brings back the state after that refund, twice in a row.
- Stock and places sold to somebody else: the restore takes what is there, the other order's cancel gives the rest to the restored one, and nothing is left over once both are cancelled.
- The API's dry run writes nothing, a restore asked again changes nothing, and each step has its audit row.

## What was only read?
- The referral reward (`referral-programme.md`: the whole reward is given again), the one-use key code, the withdrawals, the waiting e-mails, the unpaid transfer sweep (counts its days from the restore), the ERP order card (its steps follow the order's state).
- Orders have no recycle bin: a deleted order is gone.

## What was left?
- The Workspace's notice after a restore does not name stock that was missing, a booking that stays cancelled and a stopped subscription (issue #23933); View Order does since PR #23945 (`order-restore-says-missing.md`).

Related: docs/memory/commerce/order-restore.md, docs/memory/commerce/order-cancel-hunt.md, docs/memory/commerce/order-cancel-overview.md
