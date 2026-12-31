---
name: stock-holds-placing
description: Where submit_order.php places the stock hold before the payment (SH3), the way back when units are not free, a payment's return, and the releases on a failed payment and at the cart
module: stock_holds
---

## Where is it placed? (SH3)
- `submit_order.php`, once every check has passed (the "if an error or notice exists" way back) and right before the payment switch: `pg_order_stock_hold_check()` (`includes/fn/order_checks.php`) asks `pg_stock_hold_place()`, for every submit but a payment's return (`pg_payment_is_return_mode()`), with or without a charge.
- Not placed: the cart is checked again with `check_inventory()`, which now counts the other checkout's hold and cuts or removes the line with its notice; a lock not got (no notice from the check) adds "We're sorry, the availability of an item in your order could not be confirmed…". Logged, nothing charged, back to the checkout page.
- A payment's return (3-D Secure, a service's page, PayPal) is not held again: the payment may be taken. One that outlived its 15 minutes completes as before and, the stock gone, raises the `oversold` bell (`order-oversold-warning.md`).
- The return checks neither the stock nor other orders' holds: no line is cut or taken off (`paid-order-stock-gone.md`, #18222).

## When does the visitor's own way release it?
- `submit_order.php`: every way back to the checkout page after the placing (a refused card in the request or on the 3-D Secure return, a gateway error, a method not available) releases first, and so does the "error or notice" way back before it (a hold left by an earlier submit).
- Two ways back keep them until they run out: a payment nobody knows the result of, and a request that found another one paying the order. `pg_stock_hold_unclear()` marks the order's rows (`created_at` 0). Architect (2026-12-31): the money may have been taken. A refusal releases at once, also when a second request came in between.
- Every way back asks one function, `pg_stock_hold_release_left()`: the cart pages, the saved cart opened again (`cart_saved.php`), the storefront API's cart. It releases nothing while an unexpired row has the mark. The mark is on the rows, not in the session, so another browser and the API find it.
- Placing again lifts the mark (it writes the time). A try that ends without an answer sets it again: `submit_order.php` for every answer, the API in `pg_api_order_payment_failed()`. So also when no charge was sent because the first payment, asked before it, still gave no answer.
- The service says later that the payment was not taken (`pg_order_under_payment()` answers `free` after asking): the mark goes, and that way back frees the units.
- For a payment that can be asked about, the API answers 409 `cart_being_paid` and another browser's cart stays closed before any release. The mark counts there for an add-on driver's payment, which nobody can ask about, and for the visit that started the payment.
- The return to the cart: `get_shopping_cart()`, `get_express_order()` and the designer's cart and express order widgets (`widgets_cart.php`, only on a real visit, never the designer's Preview) release on render; the next submit places again. The widgets released nothing before #13295: a designer-built shop kept a left payment's units held for 15 minutes.
- A payment a service reports failed by its own message keeps its rows until they run out (15 minutes).
- Completion (`pg_order_complete_lines()` after the takes) and the rest: `stock-holds-record.md`. Pins: `tests/stock_holds_test.php` (`test_stock_holds_submit_*`, `_completion_releases_with_take`, `_cart_return_releases`, `_unclear_payment_outlasts_every_way_back`).
