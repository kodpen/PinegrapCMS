---
name: order-exchanges-rules
description: Plan order-exchanges, the rules every step keeps: the wish on a return line, the exchange order's price, shipping and payment, an order sent again, what counts these orders, what is stored
---
## What may a buyer wish?
- Per returned line: money back, or another variant of the same product that can be bought now, for the quantity returned. A product with no other variant offers money back only.
- The wish binds nobody: staff see it, may change it, and nothing is reserved until the exchange order is made. Where returns are off for buyers, staff record the wish themselves.

## How is the exchange order made?
- By staff, from a return that is approved or further; one exchange order a return. It is the buyer's order in every way: stock, delivery, mails, its own invoice.
- A line costs what the buyer paid for the returned piece, plus or less the difference between the two variants' prices of today. Staff may change a line before the order is made, never after.
- Shipping is free unless the shop's setting says an exchange is charged as the checkout charges (`config_text`, free first).
- The return pays it: the order is marked paid for what the return is worth, with the return as its reference. More to pay is asked from the buyer as an order placed by staff asks it today; what is left over goes back as the return's refund.
- The return's refund columns hold only money that went back; what the return paid is a column of the exchange order, written once at its opening (owner, 2026-12-26, poll 575, `workflow/decisions-made-schema-127.md`). A cancelled exchange order frees the return to be refunded or exchanged again.
- No coupon, offer, points or gift card is spent on it by itself; it earns what an order of its sum earns.

## How is an order sent again?
- By staff who manage commerce, from an order that has a delivery: chosen lines, price 0, shipping 0, a reason, the delivery's address. It takes stock and is shipped as any order.
- It asks no payment and earns nothing: no points, commission, referral or offer. Its papers are a delivery note; whether a country wants a zero invoice is asked of the architect before it is built.
- One order may be sent again more than once; each names the first order.

## What counts these orders?
- An order that follows another is no new sale: the offers' "new customer" and limits, the customer's order count and rhythm, conversion figures and "first order" events leave it out. Money reports count its sums as they are, and name such orders in a line of their own where they list orders.
- A return, a withdrawal statement and an exchange of the new order's lines work on it as on any order.

## What is stored?
- Owner (2026-12-25, poll 496), in the open version's step: `order_return_items.exchange_product_id` INT UNSIGNED NOT NULL DEFAULT 0 (0 is money back); `order_returns.exchange_order_id` INT UNSIGNED NOT NULL DEFAULT 0; `orders.follows_order_id` INT UNSIGNED NOT NULL DEFAULT 0 with an index; `orders.follows_kind` VARCHAR(16) NOT NULL DEFAULT '' (`exchange`, `resend_broken`, `resend_lost`, `resend_wrong`, `resend_other`), checked in code.
- No table of payments; the reason's words go into the order's staff note, a column of its own beside the buyer's `orders.notes` (owner, 2026-12-26, poll 576).

## What else holds?
- Every text through `lang()`, mails in the order's language; the API and MCP reach whatever the panel does.
- Marketplace orders are neither exchanged nor sent again from here: the marketplace runs both.
