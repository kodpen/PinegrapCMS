---
name: order-exchanges-scope
description: What exchanges and orders sent again cover and leave out, the rules binding every part, what is stored, where each part is written, and the PRs of the finished plan
---

## What was built, and why?
- Before, a buyer who wanted another size returned the goods, was paid back and ordered again, paying shipping twice; a broken or lost parcel could not be sent again, as Create Order made counter sales only.
- Owner (2026-12-25, poll 490, `workflow/decisions-made-product-341.md`): three parts. The buyer's wish for another size or colour on a return; a linked order the return pays; an order staff send again at no price, with a reason.
- The first order's lines are never changed: its invoice, points and commission hang on them. An exchange order and an order sent again are orders of their own that name the order they follow.

## Which rules bind every part?
- The wish binds nobody: staff see it, may change it, and nothing is reserved until the exchange order is made.
- One exchange order a return, made by staff from a return that is approved or further. It is the buyer's order in every way: stock, delivery, mails, its own invoice. A line may be changed before the order is made, never after.
- Shipping is free unless the shop's setting charges an exchange as the checkout charges. No coupon, offer, points or gift card is spent on it by itself; it earns what an order of its sum earns.
- The return pays it. A return's refund columns hold only money that went back (owner, poll 575, `workflow/decisions-made-schema-127.md`); a cancelled exchange order frees the return to be refunded or exchanged again.
- An order sent again asks no payment and earns nothing: no points, commission, referral or offer. One order may be sent again more than once; each names the first order.
- An order that follows another is no new sale. Money reports count its sums as they are.
- A return, a withdrawal statement and an exchange work on such an order as on any order.

## What is left out?
- Changing an order's lines after it is placed.
- An exchange for another product by the buyer's own pick; staff may put any product on the exchange order.
- A claim against the carrier for a lost parcel.
- Marketplace orders: the marketplace runs its own exchanges and second sendings.

## What is stored?
- Owner (polls 496, 575, 576): `order_return_items.exchange_product_id` (0 is money back), `order_returns.exchange_order_id`, `orders.follows_order_id` (indexed), `orders.follows_kind` (`exchange`, `resend_broken`, `resend_lost`, `resend_wrong`, `resend_other`, checked in code), `orders.return_paid`, `orders.staff_note` (the reason's words, beside the buyer's `orders.notes`).
- No table of payments (`workflow/decisions-made-schema-109.md`).

## Where is each part written?
- The wish: `order-return-exchange-wish.md`. The Exchange card and its button: `order-exchange-press.md`. A line's price and tax: `order-exchange-made.md`.
- How such an order is written, shipped, completed and taken back, and "Send again": `order-follow.md`. Where the two orders name each other: `order-follow-named.md`.
- Counts and take-backs: `order-follows-counts.md`. Revenue: `order-exchange-revenue.md`. The Tax Report: `tax-report-exchanges.md`.
- The Site API, MCP, webhooks and flows: `api/api-follows-order.md`, `api/api-follows-order-moves.md`. The books connection: `api/accounting-sync-exchange.md`.
- Papers and the affiliate's commission: `workflow/decisions-made-product-401.md`.

## Which PRs?
- #20823 (the wish), #21432, #21455, #21668 (the exchange order), #21441 (Send again), #21642, #21810, #21918, #22032 (names, counts, the API), #21808, #21809, #21924 (revenue, tax, the books).

Related: docs/memory/commerce/order-returns-scope.md, docs/memory/commerce/order-follow.md