---
name: bug-hunt-areas-express-order-widget
description: Bug hunt of the express order widget (2026-12-02, #12844): quantities on Complete Order, surcharge by method, market cart's Amount charged row; what read clean
module: widgets_cart, widgets_express_order
---

## Which area was hunted?
- The express order widget of designed pages: `_render_system_widget_express_order()` and `pg_express_order_*()` in `includes/fn/widgets_cart.php`, `includes/fn/widgets_express_order.php` (prefill, tokens, page script), the live tax action `pg_panel_eo_tax_totals()`, and the posted form's path through `express_order.php` and `submit_order()`.

## What did the hunt fix?
- A quantity changed on the page and sent with "Complete Order" was ignored (`express_order.php` writes quantities only on an update): the order was placed at the old quantity. It is now taken as an update with a notice (`commerce/express-order-method-and-quantities.md`).
- With a card surcharge set, the surcharge row and the surcharged total stayed on screen while PayPal or offline payment was picked; `submit_order()` charges it only on the card. The page script now follows the method picked.
- In a market cart (EUR) the widget's "Amount charged" row printed the cart's figure with the base symbol and code and added the exchange-rate note; the row's flag and the note now ask `pg_order_display_converts()` (`commerce/order-currency-screens.md`). The order preview widget's note reads the same helper.

## What was read clean?
- The totals against `submit_order()`: lines charged today, discount cap and its tax, gift cards and store credit, settled shipping and surcharge, the posted `total` / `total_with_surcharge` and the refusal check.
- The tax address on render and on each address edit (`eo_tax_totals`), billing same as shipping with one recipient, the address book write (whole address only), the billing tick boxes, the recipient loop's tokens (escaped), item tokens, saved-address payloads, a translated page's api.php address.

## What is left?
- Two applied rows of one card count twice in the widget's gift card balance; `submit_order()` drops the repeat and refuses the first submit once.
- A total drawn as 0 (free lines, shipping not yet picked) draws no payment methods and does not move with a paid shipping pick; the first submit is refused once.
- A recurring start date picked on the page as today is counted only after the first submit (one refusal).

Related: docs/memory/commerce/express-order-method-and-quantities.md, docs/memory/commerce/order-currency-screens.md
