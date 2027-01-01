---
name: product-page-refused-quantity
description: A refused quantity on the product page keeps the chosen options, recipient and typed fields; the cart's quantity notices name the product as the cart line does
module: product_page_refused, ecommerce
---

## What stays on the product page when a quantity is refused?
- Architect (2027-01-01): the options and the other typed fields stay in place; only the quantity is marked as wrong.
- The variant chosen with its price and picture, the recipient (a new name too) and the typed quantity, with the red frame and `aria-invalid`. The same after every refusal of `catalog_detail.php` once the product is known: not a number, 0, the widget's least and most, the stock, a pre-order's limit, the pieces of a product form, the customer's limit, a recipient without a name, a donation's amount.
- The product form and the gift card's fields are asked in the cart, not on the product page, so there is nothing of them to keep.

## How does the designed page (Product Detail widget) keep them?
- `pg_product_page_refused_path()` sends the visitor to the address of the variant chosen: the form's `drawn_address` says which part of its address names the product or the set. It writes the new address to the form's `current_url` too, as liveform drops the values and the error of a form kept for another address.
- Where the widget's product group leaves a variant without a page of its own there is no `drawn_address`: the set's page opens on the variant sent back (`$_civ_kept_first`).
- `pg_product_page_typed()` reads the form before the Messages node empties it; `pg_product_page_typed_boxes()` and `pg_cart_refused_qty_box()` write on the finished markup, so a typed `^^token^^` is never filled.
- A product refused itself (off sale, sold out, options that fit none) is not chosen again.

## And the classic page?
- It kept all of it already: its fields are drawn from the form in the session, and its script starts from the drop-downs.

## What was the symptom?
- A wrong quantity on a designed page brought the first variant back, with quantity 1 and "myself"; a second press put the wrong color in the cart. 2026.4.10 does the same.

## How do the cart's notices name the product?
- Architect (2027-01-01): with the name the cart line shows; the SKU only where there is no public name.
- `pg_cart_notice_product_name($short_description, $name)` (`ecommerce.php`), over `pg_product_store_name()`: the fixed, least and most quantity, the stock checks (bundles too), the event dates, and a product taken off sale at checkout. They read "MUG-1 - Mug" before.
- Left with "SKU - name": `pg_shipping_refused_names()` (Create Order reads the same answer) and the quick add lists ([[cart-quick-add-nameless-product]]).

Tests: `tests/product_page_refused_test.php`.

Related: docs/memory/commerce/cart-posted-quantity.md, docs/memory/commerce/cart-refused-quantity-designed.md, docs/memory/commerce/product-page-donation-amount.md
