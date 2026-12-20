---
name: cart-widget-row-link
description: Where the Shopping Cart widget's own rows link the product name (__item_url): the product under the detail page, '#' without one or for a switched-off product (#17043)
module: widgets_cart
---

## Where does a cart row's product link go?
- The Shopping Cart widget's own rows (`__item_url`, `includes/fn/widgets_cart.php`) link to the product under the detail page: the page picked in the widget's settings (`detail_page_id`), else the site's Catalog Detail page (`pg_sw_catalog_detail_page_name()`).
- The link is built by `pg_sw_order_item_url()` (`widgets_lists_order.php`), the same builder as the order view, the mini cart and the express order's list. An empty answer becomes `#`.

## When is the link '#'?
- The site has no detail page: a bare `/<product address>` answered 404 before #17043.
- The product was switched off after the line was added (`p.enabled = 0`); the cart query selects `p.enabled AS product_enabled` for it.
- The product has no address.

## What does the express order read?
- Its item query (`widgets_cart.php`, the express order's renderer) selects `p.enabled AS product_enabled` too, so its "Products in the cart" list (`pg_sw_list_checkout_cart_items()`) does not link a switched-off product.

## How is it tested?
- `tests/cart_widget_row_link_test.php`: the row link goes through the builder, both queries select the flag, the builder's three answers.
