---
name: express-order-method-and-quantities
description: Express order: the surcharged total shown only while the card pays; a quantity changed before Complete Order taken as an update (#12844)
module: widgets_express_order
---

## Which total is shown for the payment method picked? (#12844)
- The card surcharge is charged only when the card pays. `_eo_render_widget_js()`'s `showTotalForMethod()` shows the surcharge row and the total with it while "Credit/Debit Card" is picked (or the only method), the total without it for another; the live tax answer and a shipping pick move both figures. Before, PayPal or offline payment showed the surcharged total.

## What happens to a quantity changed before "Complete Order"? (#12844)
- `express_order.php` writes quantities only on an update. A submit whose quantity boxes differ from the cart (`pg_express_order_quantities_changed()`, `tests/express_order_quantity_submit_test.php`) is taken as an update with the notice "Your quantities have been updated…". Before, the order was placed at the old quantity. Classic page and widget alike.

Related: docs/memory/commerce/express-order-widget-totals.md
