---
name: counter-sale-required-product
description: Create Order adds the product another product requires (a bottle or keg deposit) as its own line, says which product asks for it, and the order's history says who took it off (#20629)
module: counter_sale_required
---

## What does Create Order do with a product that requires another?
- A set in the cart that contains the required product holds it, at the till and on the site (`pg_required_products_held()`): five games for a shop with their add-on need no sixth.
- It adds the required product as a line of its own, by the site's own rule (`pg_required_product_add()`): one unit, only when the cart holds none. Before #20629 the counter sold the product alone and said nothing, so a deposit was lost at the till.
- The quantity does not follow (five kegs, one deposit), as on the site. What the required product requires in turn comes too; a circle ends.
- The till's own stock is asked first (`local_sale_stock_error()`). The site's check in `pg_required_product_add()` then holds too, as it counts the default location among its places.

## What does the person see?
- "Required by …" under the added line; "Not in the cart: …, which it requires" under the product whose required one is not there. A toast says what was added.
- A required product that is sold out, disabled, deleted or a gift card does not stop the sale: a warning names the reason. The person could take the line off anyway.

## Can it be taken off, and does it come back?
- Yes, by anybody at the till. It is added only as the product that asks comes onto the cart, so a second scan, a quantity or the completion never brings it back. Removing that product and scanning it again asks anew.
- Taking the asking product off takes the required line with it when the till added it, its quantity is still 1 and no other line asks for it; the site leaves it in the cart.

## Where does the order say who took it off?
- At completion, `pg_counter_required_log()` writes a Site Log line under that person and an `update` of the order in the audit trail (`taken_off_by`). A product that never was on the cart is logged without a name.
- The name waits in the session (`local_sale_required`, tied to the cart's id): after a new sign-in the cart is still there, the name is not, and the line says only that it was sold without it. No column was added for it.

## And the API?
- `POST /orders` stays as sent: neither completed with the line nor refused; `includes/api/schema.php` says so. Architect (2026-12-25).

Tests: `tests/counter_sale_required_test.php`. Related: `counter-sale-cart-session.md`.
