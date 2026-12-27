---
name: widget-cart-load
description: How the cart and checkout widgets' files are loaded since functions.php no longer names them: who calls pg_widget_load(), where the functions others ask went, what it saved
module: widgets_cart, widgets_cart_link, widgets_express_order, widgets_order_preview, widgets_order_form, widgets_shipping_address, widgets_shipping_method, widgets_billing_information
---

## Who loads the cart and checkout widgets' files?
- `pg_widget_load()` (`includes/fn/widget_load.php`), eight families of one file each: `cart`, `cart_link`, `express_order`, `order_preview`, `order_form`, `shipping_address`, `shipping_method`, `billing_information`. The caller names the family before the first line that names one of its functions, inside the function that needs it.
- Outside a drawn widget: `cart_action.php`, `submit_order.php`, `express_order.php`, `shopping_cart.php`, `order_form.php`, `order_preview.php`, `shipping_address_and_arrival.php`, `get_express_order.php`, `get_order_preview.php`, `panel/commerce.php`, `designer_screen.php`, `fn/cart_saved.php`, `cart_tax_inside.php`, `event_ticket_form.php`, `maintenance_mode.php`, `site_legal.php`, `tax_parts_lines.php`.
- The families call each other (the order preview draws the cart's lines): each loads the other where it asks it.

## Where did the functions many files ask go?
- `pg_sw_cart_url()` and `_pg_op_subtree_marks()`: `widgets.php`. `_eo_apply_visibility_bindings()` and `pg_cart_extra_loops()`: `widgets_lists.php`. `_pg_op_price_text()` and `pg_cart_schedule_rules()`: `widgets_lists_cart.php`. `pg_cart_fill_section_box()`: `widgets_fill.php`. `_pg_sa_page_id()`: `widget_helpers.php`.
- The cart link stands in most page headers: its renderer has a file of its own (`widgets_cart_link.php`), so such a page does not bring the cart's 82 functions.

## What did it save?
Measured 2026-12-26 (#21811), peak MB without OPcache. The bare loads at CI's path, before → after:

| Load | 7.1 | 8.6 |
|---|---|---|
| visitor's page | 79.6 → 77.0 | 77.2 → 72.3 |
| panel screen | 84.6 → 82.0 | 81.8 → 79.4 |
| general job, nothing due | 85.5 → 82.8 | 82.6 → 80.1 |
| Site API call | 143.4 → 140.8 | 135.6 → 133.2 |

- A whole visitor's request on a sandbox costs less with the widgets too, as a step brings its own files only:

| Page | 7.1 | 8.6 |
|---|---|---|
| home page, cart link in its header | 83.8 → 81.2 | 80.8 → 78.4 |
| cart | 85.3 → 84.4 | 82.4 → 81.7 |
| order form | 84.5 → 82.9 | 81.7 → 80.2 |
| billing information | 85.2 → 83.9 | 82.4 → 81.2 |
| order preview | 85.4 → 84.9 | 82.6 → 82.1 |
| express order, the dearest | 89.7 → 89.0 | 86.3 → 85.7 |

## How is it proved?
- `tests/widget_load_test.php` draws every kind of the families in a request that loads what `functions.php` does; `tests/functions_manifest_load_test.php` names a caller without a load.
- Orders placed on a sandbox through the express order, the long checkout and billing information to order preview, on both codes: the same totals, rows and e-mails.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md, docs/memory/core/widget-comments-load.md
