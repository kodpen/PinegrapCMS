---
name: base-currency-move-sale-places
description: Where a base currency move holds a new sale (BC5c): each way that takes a catalogue price and where it asks, a form's fee and a booking's deposit, the stuck move
module: base_move_in_flight
---

## What is the rule?
- `base-currency-move-sale-held.md`. The measure is `pg_base_move_waits()`; `pg_base_move_sale_held()` (`includes/fn/base_move_sale.php`) asks it, and the sentence is `pg_base_move_sale_text()`. No place keeps a rule of its own.

## Which ways put a product into a cart, and where does each ask?
| Way | Where it asks |
|---|---|
| product page, catalogue cards, listing and search widgets | `catalog_detail.php` |
| add to cart button without a page load, "myself" up-sell | `add_to_cart.php` |
| order form page | `order_form.php` |
| quick add and offers to accept (up-sell), classic cart | `shopping_cart.php` |
| the same on the designed cart | `cart_action.php` |
| the same on the express order | `express_order.php` |
| Reorder in the order history | `order_history_reorder.php` |
| an event's Reserve button | `reserve_calendar_event.php` |
| a cart quote's link | `pg_cart_quote_apply()` |
| a customer rhythm link | `pg_customer_rhythm_link_apply()` |
| a product another one requires | `pg_required_product_add()` |
- A gift card is a product line: held by the same ways. `tests/base_move_sale_test.php` finds every caller of `add_order_item()` and fails for one that does not ask.

## Which ways place an order?
- Order preview and express order, classic and designed: `pg_base_move_cart_confirm()`, which `submit_order()` asks before the payment and never on a payment's return.
- Create Order in the panel: `local_sale_add_item()`, `local_sale_set_qty()` and `local_sale_complete()`.
- `POST /orders` of the API: 503 with `Retry-After`, a dry run too.
- A form's fee and a booking's deposit: before their payment is asked.

## What is not held?
- A payment that has started, a payment service's message, a renewal (`base-currency-move-priced-before.md`), a marketplace's order (its own prices), an order already placed that is paid later.
- A quantity changed in the cart, a line saved for later put back: no order comes of it while the submit is held.

Related: docs/memory/commerce/base-currency-move-sale-held.md, docs/memory/commerce/base-currency-move-catalogue-job.md, docs/memory/commerce/base-currency-move-priced-before.md
