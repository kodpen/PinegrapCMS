---
name: bug-hunt-areas-express-order-widget
description: The bug hunt of the express order widget (2026-12-02): what was fixed and what was read clean
module: widgets_cart, widgets_express_order
---

## Which area was hunted?
- The express order widget of designed pages: `_render_system_widget_express_order()` and `pg_express_order_*()` in `includes/fn/widgets_cart.php`, `includes/fn/widgets_express_order.php`, and the posted form's path through `express_order.php` and `submit_order()`.

Related: docs/memory/commerce/express-order-widget-totals.md
