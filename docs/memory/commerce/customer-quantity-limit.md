---
name: customer-quantity-limit
description: Max. Quantity of a product may count the customer's earlier orders, all time or the last N days (products.maximum_quantity_scope): what counts, and the one function every door asks
module: customer_quantity_limit
---

## How many of a product may this customer still take?
- `pg_customer_quantity_left($product, $taken, $may_tell)` (`includes/fn/customer_quantity_limit.php`, pure) answers it for every door: `limited` (bool), `left` (int, null when not limited), `told` (bool), `sentence` (plain text, '' when not limited). Every screen shows `sentence` and never `left` when `told` is false.
- `functions.php` does not load the file (`platform/request-memory-limit.md`): each function that asks loads it by a plain `require_once` just before, never behind `function_exists()`, so a missing file stops the order. A test in `tests/customer_quantity_limit_test.php` finds a caller that does not.
- `products.maximum_quantity_scope`: 0, the default, is the limit of one order line as before (`cart-quantity-limits-offer-gift.md`); 1 counts the customer's earlier orders too. `products.maximum_quantity_days`: 0 all time, else the last N days from the order's date. With a Max. Quantity of 0 neither limits anything.
- A screen with a product and no order: `pg_customer_quantity_answers()` over one line row, with `pg_offer_current_customer_orders_sql()` when `pg_customer_quantity_may_tell()` is true and '' when it is not.

## Which pieces count?
- Placed orders (`complete`, `exported`) of the same customer, a pending payment included; the customer is `offer-same-customer.md`'s, plus a contact's own counter sales. The order being placed never counts itself.
- Not: a cancelled order, a gift line of an offer, a piece on a return that was received or refunded (a return `rejected` or `given_back` does not take it off).
- A dated ticket counts each date by itself (`calendar_event_id` and `recurrence_number`). A bundle is a product of its own: its parts do not count to a part's limit.
- With scope 1 all lines and recipients of one product in an order share the limit, the earlier line first; each recipient has a limit of its own only with scope 0.
- A subscription's renewal and a marketplace order count as earlier orders but are never refused.

## Who may read how many are left?
- Only a signed-in account whose address is proven, and the shop's own API caller. A guest and an account whose address is not proven read the shop's own rule. Architect (2026-12-25): every screen follows `told`.
- The cart holds a guest and such an account to the product's maximum alone; the submit counts the orders, and its sentence is the same whatever the count.

## Which doors ask?
- Cart: the end of `check_quantity()` calls `pg_customer_quantity_hold_cart()`: it lowers a line, or takes it off when nothing is left or less than the product's minimum.
- Checkout: `pg_order_uses_check()` (`includes/fn/order_checks.php`), called by `submit_order.php`, asks `pg_customer_quantity_check_order($order_id)` after the offers' check, never on a payment's return. `over` and `busy` are errors (red), not notices.
- `POST /orders`: `pg_customer_quantity_check()` over the rows with `pg_customer_quantity_contact($contact_id)`: 422 `customer_quantity_limit`. A walk-in sale is held to the maximum alone. The counter sale in the panel does not ask.
- A new route that places an order (a storefront route) calls `pg_customer_quantity_check_order()` once the billing address is written, before the payment, and refuses with the same code.

## What of two orders at the same moment?
- `pg_customer_quantity_lock()` holds named locks for the account, the contact and each address until the request ends, as an offer's do (`offer-use-at-submit.md`); the second order waits up to ten seconds, then counts the first. A payment finished by a later request is not covered, as for offers.
