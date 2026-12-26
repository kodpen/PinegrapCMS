---
name: widget-cart-load
description: How the cart and checkout widgets' seven files are loaded since functions.php no longer names them: who calls pg_widget_load(), which small functions every page still has, what it saved
module: widgets_cart, widgets_express_order, widgets_order_preview, widgets_order_form, widgets_shipping_address, widgets_shipping_method, widgets_billing_information
---

## Who loads the cart and checkout widgets' files?
- `pg_widget_load()` (`includes/fn/widget_load.php`), called before the first line that names one of their functions: `core/widget-files-load.md`.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md, docs/memory/core/widget-comments-load.md
