---
name: cart-widget-rows-and-groups
description: Cart widget row types (donation, offer gift, normal), pending offers own-form rule, the Shipping row its Total needs, tax/shipping notice, recipient and recurring heading bands
---

## Which cart row types exist? (legacy `get_shopping_cart.php:770-815` branching)
| Row | Quantity control | Token |
|---|---|---|
| `selection_type='donation'` | amount box with currency prefix (`donations[<id>]`) | `__item_is_donation` |
| `added_by_offer=1` | plain number, not editable | `__item_added_by_offer` |
| normal | qty stepper | none |
- Donation amount in `cart_action.php`: thousands separator stripped, divided by the rate, converted to kuruş with `round()`; a line <= 0 is deleted.

## How are pending offers (campaign gifts) drawn?
- `_pg_render_pending_offers()`, section binding `pending_offers`, token `__pending_offers`.
- It has its OWN `<form>`: inside the cart update form the HTML parser drops the inner form and "Ekle" submits the wrong form.
- Field names must match legacy exactly (`add_pending_offers()` parses with substr/explode).
- `cart_action.php` calls `add_pending_offers($lf, false)`: without `false` the function redirects to `PATH . get_page_name($_POST['page_id'])` and exits. The gift form posts no `page_id`, so Add landed on `/` and skipped the offer refresh (#9907). The classic `shopping_cart.php` / `express_order.php` keep the redirect.

## What does the tax/shipping notice say?
- `_pg_cart_tax_shipping_notice()` -> `__tax_shipping_notice`. It states only what is truly unknown; returns empty when neither applies.
- A figure shown above it is never "still to be calculated": a tax amount is called an estimate until the checkout took it ([[cart-tax-rate-of-today]]), a stored shipping cost the chosen method's, both finalised at checkout.

## When does the cart show a Shipping row?
- The Total holds `SUM(ship_tos.shipping_cost)`, so a row names it while that sum is above zero (flag `has_shipping_charge`). No method chosen, or a free one: no row and no "Free".
- `has_shipping_charge` is not the express order's `has_shipping_cost`, which there means "the cart needs shipping".
- Both starter layouts (`_pg_st_cart_summary()`, `style_designer.src.js`) carry the row after Tax.
- A saved layout with `__cart_total` and no `__cart_shipping` anywhere gets one at render, right before the row of the Total: `pg_cart_add_shipping_row()` copies its Subtotal row, else draws the starter's. Nothing is saved; a layout that holds the token, hidden or not, stays as it is.
- Before, a cart reopened after the shipping step showed a Total higher than its rows (#18946, fixed by #19009).
- A cost gone stale after the cart changed is still shown; the Checkout button's check decides.

## How are group heading bands built?
- The cart loop is a flat list (no legacy nested blocks). Grouping uses "mark the first row of the run": rows are sorted first, then the loop keeps a cursor to find the group head and fills the band token only on that row.
| Group | Sorting | Band token |
|---|---|---|
| Recipient | SQL `ORDER BY ship_to_id, id` | `__item_recipient_heading` |
| Recurring | PHP `usort` (recipient -> today/recurring -> id) | `__item_recurring_heading` |
- The recurring split cannot be sorted in SQL: `is_recurring` depends on a date comparison. `_pg_cart_row_charged_later()` decides it with `pg_order_line_charged_today()`, the rule `submit_order()` charges with: a recurring row whose start date is today or earlier is a today's charge (on ClearCommerce every recurring row is later). Before (#7602) only a date equal to today counted, so a row whose stored date had passed moved to "Recurring charges" and `^^__cart_today_total^^` left it out while checkout charged it.
- Recipient band shows under legacy's three conditions: shipping on + multi-recipient mode + `ship_to_id > 0`. `ship_to_id = 0` means "myself": nothing to distinguish, no band.

Related: docs/memory/commerce/cart-widget-payment-plan-and-gates.md, docs/memory/commerce/cart-charged-today.md
