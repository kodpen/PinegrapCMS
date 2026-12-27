---
name: api-follows-order-moves
description: POST /returns/{id}/exchange-order and POST /orders/{id}/send-again (Site API, MCP): the dry run, confirm_sums, why no order is made twice, how a refusal is answered
module: order_send_again_make
---

## Which functions make the order?
- The screens' own: `pg_return_exchange_order_make()` and `pg_order_send_again_make()`. The handlers in `includes/api/resources/order_follow_moves.php` turn a call into the fields of the screen's form and the answer into an API one; a rule about what may be exchanged or sent again belongs in those functions, never in the handler.

## Who may call them?
- `orders:write`; both are `moves_money`, so an application connected by signing in never sees them. The descriptions tell the assistant to ask the person each time; they are no `propose_change` kind, so no standing permission covers them.
- With the shop switched off, sending again stays open (`pg_shop_owed_writes()`: the shop owes it) and the exchange order is closed, as Create Order is.

## What does a dry run say?
- `stock`: each product, a set as its parts, with quantity, the stock now (null: not counted) and `leaves_stock`, never more than there is. `mail`: the exchange's receipt, null while the first order's checkout page sends none, or the "sent again" mail; the address is shown by the site's privacy setting.
- Exchange: `sums`, with `confirm_sums`. Sending again: `new_address`, after the same checks as the write (`pg_order_send_again_make($order, $sent, true)`, which stops before writing with code `checked`).
- A dry run of an exchange with a charged delivery writes an order that is not completed and removes it, as "Work out" on the card does: a delivery has no price without an order.

## Why is nothing made twice?
- Exchange: a return has one order. Where it exists the answer is that order with 200, asked before the write and again after a refusal, as another call may have made it meanwhile. Without `confirm_sums`, or with those of other sums, the answer is 409 `sums_not_confirmed` with the sums now.
- Sending again may rightly happen twice, so the caller says which order it knows of: `last_order_id`, left out for none. An order made since is 409 `order_already_follows` with its id.

## How is a refusal answered?
- `return_in_progress` and `order_in_progress`: another request holds the lock, try again. `exchange_refused` and `order_not_sendable`: the screen's own sentence. A field: 422 with the API's name of it. `pg_order_send_again_make()` answers `code` beside `errors`, as one field, `_error`, holds three of these.

## What can go wrong when it is changed?
- An address of another country starts with no state, or the old state would be refused or kept.
- New money fields of an answer go into `ws_ai_money_names()`, or the assistant reads them as minor units.

## Tested?
- `tests/order_follow_moves_api_test.php` (the handlers over stand-ins), `tests/order_send_again_test.php` (the check alone).
- On a sandbox (2026-12-27): two exchange calls at once made one order (201 and 200), two sendings at once one (201 and 409); a dry run with a charged delivery left the number of orders as it was.

Related: docs/memory/api/api-follows-order.md, docs/memory/commerce/order-follow.md, docs/memory/api/api-returns.md
