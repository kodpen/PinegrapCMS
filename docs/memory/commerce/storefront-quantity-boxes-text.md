---
name: storefront-quantity-boxes-text
description: Every quantity box a buyer types into (cart, Express Order, order form, product page) is a text box, so "1,5" is refused and not sold as 15 (#19859); its limits are held on the server
module: ecommerce, widgets_attrs, widgets_catalog, widgets_express_order, widgets_order_form
---

## Why is a quantity box no number box?
- In a browser whose language writes a point, a number box drops the comma: `1,5` reached the server as 15 and 15 were sold. As text it arrives as typed and `pg_cart_posted_quantity()` refuses it: "Please enter a valid quantity.".

## Which boxes are text?
- The cart lines and the quick add of the classic cart and Express Order, the order form's list and single quantity, the product page: the layouts in `includes/templates/`, the built-in ones in `get_*.php` and the sample site's in `data/backups/*/layouts/`.
- The designed product page, express order and order form. A design saved with a number box needs no change: `pg_sw_quantity_boxes_as_text()` (`includes/fn/widgets_attrs.php`) turns it into a text box on the widget's finished output.
- A custom layout a running site already stores keeps its number box until someone edits it.

## What holds the minimum and maximum now?
- `min` and `max` do nothing on a text box. The designed product page's own Min and Max quantity are held by `catalog_detail.php`: the form names its widget (`pg_widget_id`) and `pg_civ_quantity_refusal()` answers. Stock and the product's own limits were checked on the server before.
- A tenth digit is refused on the product page. A donation's typed quantity that cannot be read is refused on the product page and the order form; it fell back to the default quantity without a word.

## Do the arrow keys still step the box?
- On the designed cart, express order, product page and order form: `_pg_qty_stepper_inline_js()`, within the box's `min` and `max`. On the classic pages no: they have no stepper script.

## How is a refused box marked on the designed express order?
- `_eo_refused_qty_box()`: the red frame without Bootstrap's error icon, which hid "250" in the narrow box between the two buttons.

Tests: `tests/storefront_quantity_boxes_test.php` (its first test refuses a number box on any of these pages).

Related: docs/memory/commerce/cart-posted-quantity.md, docs/memory/commerce/cart-refused-quantity-designed.md, docs/memory/ui/decimal-boxes-are-text.md
