---
name: express-order-hunt
description: Express order widget bug hunt (#15958): pick lists kept on redraw, quantity side effects; what read clean (prices, recipients, totals, escaping, script text) and what was left
module: widgets_express_order
---

## What did the hunt fix? (#15958)
- A pick list the designer filled with its own options (a salutation, an address type, any select bound with `eo_field` or named like a known field) came back on its first option after a refused submit: both walkers wrote a `value` attribute on the `<select>`, which a browser ignores.
- `pg_eo_select_pick()` now selects the matching option (by value, else text; inside an optgroup too); nothing posted keeps the designer's own selection. Test: `tests/express_order_select_prefill_test.php`. The country select (options injected) and empty lists (`pg_eo_fill_empty_selects()`) were already right.
- A quantity written on the page now trims the line's units and recharges a complete recipient's shipping (`express-order-method-and-quantities.md`).

## What read clean?
- Prices: a posted `donations[<id>]` for a line that is no donation is overwritten by `update_order_item_prices()` before the order is charged; quantities go through `pg_cart_posted_quantity()` and the offer-line guard. Quick add adds only enabled products, a donation amount only for a donation product.
- Recipients: the posted `shipping_<rid>_` fields are read for the order's own `ship_tos` only (`express_order.php`, `pg_express_order_live_tax_fields()`); the saved-address select and the recipient prefill read the signed-in viewer's own `address_book` rows and the contact's own orders; the cart link resets the billing details.
- Totals: the hidden `total` / `total_with_surcharge` and the live tax answer are base minor units through `round()`; no `(int)` cut on money in the widget.
- Escaping: recipient tokens, the checkout recipients list (raw only for `_html` tokens), applied offers, upsell offers, saved cart link, shipping section labels.
- Script text and the terms box: every visitor string of the widget script comes through `lang()`; `agree_terms` is the widget's own box, apart from the server's `terms` check (`checkout-terms-checkbox.md`).

## What was left?
- A recipient whose lines are all saved for later (`cart-save-for-later.md`) is still listed by the widget and `express_order.php`, which ask its address; whether its shipping is charged was not verified.
- A designer's own `checked` on a tick box the server does not prefill (`billing_same_as_shipping`) is dropped on the first view: the walker cannot tell "never posted" from "unticked".
