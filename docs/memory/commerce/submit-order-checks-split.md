---
name: submit-order-checks-split
description: The checks submit_order() makes before the payment and the contact a checkout writes, as functions an API call can use too: which, in what order, how they answer
module: order_checks, checkout_contact
---

## Which checks of `submit_order()` are functions?
In this order, all in `includes/fn/order_checks.php`:
- `pg_order_lines_check($order_id, $products, $liveform, $returned)`: lines of a product gone or off, a moved base currency, "Prices include tax" turned, quantity limits, a gift card line over its limit, stock, event places, product forms, required products, a free line alone in a shipment.
- Then `submit_order()` itself compares the total with the one the page showed, and `pg_checkout_cards_check()` what the gift cards and store credit give with what it showed.
- `pg_order_minimum_check($order_id, $liveform, $returned)`: the contact group's minimum order.
- `pg_order_total_refusal()`: a total above 2147483647 cents (21,474,836.47) is refused before the payment, here, at the storefront API's confirm and at the counter sale (`pg_local_order_check()`); it was stored as that figure. `orders.total` is bigint now (`release/columns-open-issues-step.md`), the refusal stays: the rows of its payment, refund and lines are still int.
- Then the page's pre-save code runs, so it finds what the checks above left.
- `pg_order_uses_check($order_id, $liveform)`: the offers in use and a product's maximum per customer, under their locks until the request ends.
- `pg_order_stock_hold_check($order_id, $liveform)`: the units are held; `placed` false when the order goes back.

## How do they answer?
- Through the liveform: an error or a notice sends the order back, as on the website. They redirect nowhere and read no page.
- On a payment's return (`$returned`) only the gift card limit and the free line alone are asked: the money may be taken already.

## Where is the contact of a checkout written?
In `includes/fn/checkout_contact.php`, for `submit_order.php`, `express_order.php` and `billing_information.php`:
- `pg_checkout_contact_take()` finds the contact (the buyer's own, else the order's unless it is a user's, else a new one opted out), puts it in the Orders group and on the order.
- `pg_checkout_contact_write()` writes the billing block, the tax fields, the consents: [[checkout-contact-card-update]].
- `pg_checkout_contact_announce()` announces `customer.created` once, when the billing block that filled a new contact was whole. One made by a refused submit waits in `$_SESSION['ecommerce']['contact_to_announce']`. Before, a customer the purchase itself made was never announced.

## What do the callers do differently?
- `submit_order.php` takes the contact at once, even when the submit is refused later, and traces the empty row as made and then as changed.
- The other two take it only once the billing block is whole (`$billing_whole`), mark the order's billing complete and trace the filled row as made.

## Which variables does a page's own code find there?
- [[checkout-page-code-variables]]

## How do the tests read the submit in its order?
- `pg_test_checkout_source()` (`tests/helpers/checkout_source.php`) writes the moved functions back in place of their calls; `submit_order_steps_test.php` holds the rows and the order of the checks.

## What do the two callers do differently?
- `submit_order.php` takes the contact at once, even when the submit is refused later, and traces the empty row as made and then as changed.
- `express_order.php` takes it only once the billing block is whole (`$billing_whole`), marks the order's billing complete, traces the filled row as made and announces `customer.created`.
