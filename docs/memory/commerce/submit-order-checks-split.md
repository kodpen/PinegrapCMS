---
name: submit-order-checks-split
description: The checks submit_order() makes before the payment and the contact a checkout writes, as functions an API call can use too: which, in what order, how they answer
module: order_checks, checkout_contact
---

## Which checks of `submit_order()` are functions?
In this order, all in `includes/fn/order_checks.php`:
- `pg_order_lines_check($order_id, $products, $liveform, $returned)`: lines of a product gone or off, a moved base currency, "Prices include tax" turned, quantity limits, a gift card line over its limit, stock, event places, product forms, required products, a free line alone in a shipment.
- Then `submit_order()` itself compares the total with the one the page showed.
- `pg_order_minimum_check($order_id, $liveform, $returned)`: the contact group's minimum order.
- Then the page's pre-save code runs, so it finds what the checks above left.
- `pg_order_uses_check($order_id, $liveform)`: the offers in use and a product's maximum per customer, under their locks until the request ends.
- `pg_order_stock_hold_check($order_id, $liveform)`: the units are held; `placed` false when the order goes back.

## How do they answer?
- Through the liveform: an error or a notice sends the order back, as on the website. They redirect nowhere and read no page.
- On a payment's return (`$returned`) only the gift card limit and the free line alone are asked: the money may be taken already.

## Where is the contact of a checkout written?
In `includes/fn/checkout_contact.php`, for `submit_order.php` and `express_order.php`:
- `pg_checkout_contact_take()` finds the contact (the buyer's own, else the order's unless it is a user's, else a new one opted out), puts it in the Orders group and on the order.
- `pg_checkout_contact_write()` writes the billing block, the tax fields, the consents.
- `billing_information.php` still has its own copy.

## Which variables does a page's own code find in `submit_order()`?
- Pre-save and post-save code is eval'd inside the function and reads its variables; one that is gone reads as empty, without an error. So a move out of it hands the figures back under their old names: `$minimum_order`, `$offer_use`, `$customer_quantity`, `$stock_hold`, `$opt_in_written`, and `$product`, the order's last line.
- Architect (2026-12-27): 19 names are not kept, none of them says anything a page could need. Loops and notices: `$product_description`, `$tax_rule_notice`, `$over_line_id`, `$over_line_error`, `$form_field_name`, `$form_field_error`, `$index`, `$over`, `$lines_in_order`, `$required_product`, `$free_line`. The contact's UPDATE: `$sql_fax`, `$sql_tax`, `$sql_opt_in`, `$contact_old_email`, `$audit_before`. Whichever query ran last: `$query`, `$result`, `$row`.
- `test_submit_steps_a_pages_own_code_finds_its_variables` holds both lists; a name in neither is red.

## How do the tests read the submit in its order?
- `pg_test_checkout_source()` (`tests/helpers/checkout_source.php`) writes the moved functions back in place of their calls; `submit_order_steps_test.php` holds the rows and the order of the checks.

## What do the two callers do differently?
- `submit_order.php` takes the contact at once, even when the submit is refused later, and traces the empty row as made and then as changed.
- `express_order.php` takes it only once the billing block is whole (`$billing_whole`), marks the order's billing complete, traces the filled row as made and announces `customer.created`.
