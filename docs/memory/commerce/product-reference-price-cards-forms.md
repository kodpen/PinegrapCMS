---
name: product-reference-price-cards-forms
description: Reference price on cross-sell / related product cards (__related_reference_price) and order forms (widget, get_order_form.php), one read each
---

## And the cross-sell / related product cards?
- `_civ_get_cross_sell_items()` gives each item `reference_price` (text), `reference_label`, and appends the line (`pg-price-reference` span) to `price_block_html`, so the `get_cross_sell_for_product` API items carry it with no layout change.
- The `product.related` list rows: `__related_reference_price` / `__related_reference_label` (the list's `__related_` prefix; a bare `__reference_price` is the main product's). The default cross-sell part prints them under the price, shown when not empty.
- Read once: `pg_sw_list_product_read()` reads every product's related cards together (`_civ_xsell_reference_items()`, then `_civ_xsell_with_references()`); the API path reads its own cards once. PR #15242, issue #15099.

## And the order forms?
- Order form widget (`widgets_order_form.php`): one read per form, `pg_price_reference_html()` after each product's `__price_formatted`.
- Legacy Order Form page (`get_order_form.php`): one read per form; the system layout prints the line under each price; a custom layout gets `$product['reference_label']`, `reference_price`, `reference_price_info`. The starter `includes/templates/order_form.php` prints `reference_price_info`; the layout converter maps it to `none` (the widget's price carries it).
- Both build their items with `pg_price_reference_page_items()` (a row with no type is a product; groups and donations get none). The drop-down layouts (plain text select options) get no line. PR #15242.

## How was it verified?
- `price_history_test.php` (page items), `cross_sell_items_test.php`, `widget_lists_product_test.php`, `widget_default_parts_cross_sell_test.php` (editor twin), `price_reference_pages_test.php` (order forms), `layout_convert_test.php`. No database or browser run.

## Why there?
- The rule (product-reference-price-storefront.md): the price before the discount shows wherever a struck-through price shows. Issue #15099 found these places without it.

Related: docs/memory/commerce/product-reference-price-storefront.md
