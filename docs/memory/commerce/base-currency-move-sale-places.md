---
name: base-currency-move-sale-places
description: Where a base currency move holds a new sale (BC5c, #18786): each way that takes a catalogue price and where it asks, a form's fee and a booking's deposit, the stuck move, Convert Prices Now
module: base_move_sale
---

## What is the rule?
- `base-currency-move-sale-held.md`. The measure is `pg_base_move_waits()`, asked by `pg_base_move_sale_held()` for the part `PG_BASE_MOVE_SALE_PART` (`settings`; `catalogue` while the job has no such part); `pg_base_move_sale_text()` is the sentence. No place keeps a rule of its own.

## Which ways put a product into a cart, and where does each ask?
| Way | Where it asks |
|---|---|
| product page, catalogue cards, listing widgets | `catalog_detail.php` |
| add to cart without a page load, the "myself" up-sell | `add_to_cart.php` |
| order form page | `order_form.php` |
| quick add and an offer to accept: classic cart, designed cart, express order | `shopping_cart.php`, `cart_action.php`, `express_order.php` |
| Reorder in the order history | `order_history_reorder.php` |
| an event's Reserve button | `reserve_calendar_event.php` |
| a cart quote's link, a customer rhythm link | `pg_cart_quote_apply()`, `pg_customer_rhythm_link_apply()` |
| a product another one requires | `pg_required_product_add()` |
- A gift card is a product line, held by the same ways. A test fails for a file that calls `add_order_item()` or `add_pending_offers()` and does not ask.

## Which ways place an order?
- Order preview and express order, classic and designed: `pg_base_move_cart_confirm()`, which `submit_order()` asks before the payment, never on a payment's return. It marks the sentence on the checkout's form, so the customer is sent back.
- Create Order: `local_sale_add_item()`, and `pg_local_order_check()` for the completion. `POST /orders` of the API passes the same check: 503 `service_unavailable` with `Retry-After`, a dry run too.

## A form's fee and a booking's deposit
- A form sent while sales are held is refused before anything is stored; the answers stay. One drawn before the prices were converted (its signed drawn time, or the session's note of the last drawing) comes back once with today's amount.
- An open payment keeps a note in the session (`priced`: order, base, the move's moment; `pg_base_move_cart_stale()` judges it, none counts as old). Pay is refused while held; afterwards the order gets the amount of the form or the service today and is shown before anything is charged.
- An amount the visitor typed stays the figure typed, held to today's bounds.
- Seen on a reload first, the new amount is shown once more at Pay, as another window may show the old one. A payment already asked of a service is left alone until Pay is pressed again.
- A fee or deposit that is gone says why and offers no payment.

## What is not held?
- A payment that has started, a service's message, a renewal, a marketplace's order (its own prices), an order placed and paid later.
- A quantity changed in the cart or a saved line put back: the submit is held.

## When is a move stuck?
- That part still open 15 minutes after its start (`pg_base_move_sale_stuck()`): the row "Shop Prices" on System Status and the alert `base_move_stuck`, once a move. The general job, System Status and a refused sale tell it: the job itself may have stopped.
- Edit Currency then shows "Convert Prices Now" (`pg_base_move_sale_turn()`): one run of at most 10 seconds up to the end of that part, under the job's own lock.

Tests: `tests/base_move_sale_test.php`.

Related: docs/memory/commerce/base-currency-move-sale-held.md, docs/memory/commerce/base-currency-move-priced-before.md
