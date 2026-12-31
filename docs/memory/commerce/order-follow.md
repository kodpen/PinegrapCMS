---
name: order-follow
description: An order that follows another (orders.follows_order_id, follows_kind) as includes/fn/order_follow.php writes, ships, completes and takes it back; what its completion leaves out per kind
module: order_follow
---

## Which orders follow another?
- An exchange order made from a return (`follows_kind` `exchange`) and an order sent again (`resend_broken`, `resend_lost`, `resend_wrong`, `resend_other`). The rules: `order-exchanges-scope.md`. The doors that make them load the file with `require_once`; `functions.php` never does.

## Why is it not made by Create Order?
- Create Order makes a counter sale: no recipient, the base currency, no order mail. `pg_order_follow_write()` is built like a subscription's renewal order (`pg_subscription_renewal_*`): the first order's buyer, billing and delivery addresses, tax details, the ERP account it is billed to (`erp_account_id`: the mother who pays), `prices_include_tax`, language, market, currency, rate and marketing answer (`order-opt-in-nobody-asked.md`). No new rate: what was paid then is worth the same now.

## Who decides its prices?
- The caller. Nothing in the file applies an offer, a coupon, points or a gift card, and `pg_order_complete()` takes the sums as given: tried on 2026-12-26 with an automatic 10% offer and a free shipping offer switched on, the order kept its prices and total.
- `pg_order_follow_rate()` is the tax rate of a product sold today at the first line's address, with the buyer's exemption or VAT id.
- In an order sold partly without tax each line keeps its own answer (`pg_tax_exempt_line_order()`): the taxed one keeps its member state, else the EU VAT report left its tax out; an order of such lines alone is not tax-exempt.

## What does it take over beside the lines?
- The answers of the lines' product forms. `pieces` on a line names whose answers go along (numbers of the first line's pieces), renumbered from 1; without it the first ones. A product with one form for the whole line keeps it.
- A recipient's shipping form answers, unless another address was given for it (`$addresses`, by the first order's recipient id): a note for the courier is wrong there.

## How is its shipping worked out?
- `pg_order_follow_shipping()` asks the checkout's own functions for a written, incomplete order, with the offers taken off: the first order's method while it can be chosen, else the cheapest one offered; null when a price is not known. A method marked protected is offered to a signed-in member of staff alone, as in the checkout.
- A completion with `shipping` 0 sets the recipients' cost to 0 too, so the receipt and the total agree.

## How is it paid?
- `total` is its full price. With nothing due it is complete with no payment method. A `due` part makes it 'Offline Payment' with `orders.gift_card_short` holding the part (`$context['still_due']` of `pg_order_complete()`), so it waits as an order whose gift cards fell short: picking, labels and what opens on payment wait too.

## What does its completion leave out?
- `pg_order_follow_leaves_out($kind)` is the one answer, asked by `pg_order_complete()` through `$context['left_out']`. Both kinds: the "order completed" campaigns, the cancelling of the buyer's abandoned cart campaigns, the ad conversion, the experiment's goal. An affiliate, a referral code, a visit and a subscription are never named on it.
- An order sent again also leaves out the text and WhatsApp messages, the receipt mail, the new order bell with its log line (its door writes its own mail and line), the product's campaigns, the shop's private folder and all its products give (points, membership, access, gift cards, tickets, forms, comments, pages, contact groups, event places). Its stock leaves as in any order.
- An exchange gives what its own products give, as the return takes back what the first ones gave.

## What takes back one that was not completed?
- `pg_order_follow_remove()`, for an incomplete order that follows another only: its lines, recipients, answers, tax parts and notifications go with it.
