---
name: express-order-store-credit-box
description: The "Use my store credit" box of the designed Express Order page (#19697): the built-in box, the eo_store_credit place, saved pages without it, when it is drawn, two quick clicks and a lost connection
module: widgets_express_order
---

## Which box is it?
- The built-in one: `pg_credit_checkout_box_html()`, given Bootstrap classes by `pg_eo_store_credit_html()`. The post, the choice and the Remove link follow `commerce/store-credit-checkout.md`, so the box, the list of applied cards and the classic page always say the same.
- Before, credit taken off with Remove could not be put back for that order.

## Where does it stand?
- In the section `eo_store_credit`, above the code in the gift card block of both starters; a designer can move it, or show it under a condition.
- A layout without the section gets it when it is drawn (`pg_eo_add_store_credit()`): above the gift card code and its label, beside a table and never in it. The stored tree is not written.
- A layout that has the section keeps its choice, hidden or not. One that hides its gift card code gets no box either.
- The fixed layout of a widget without section bindings draws it above the payment methods.

## Who sees it?
- Whoever `pg_credit_checkout_sync()` finds credit for: a signed-in customer, gift cards on, a line that is not a gift card.
- Not on an order with nothing due today and nothing to ship (a subscription that starts later). The amount asked is the total before the cards (`$total_cents + $gc_disc_cents`): the box stays when the credit pays everything and the payment methods fold.
- The classic page asks the total after the cards, so there the box goes when the credit pays everything; only the list's X takes it off.

## What does the page's script add?
- The box's own button is pressed 300 ms after the last click: two quick clicks send the choice the box ends on. Pressed at each click, the first one won.
- Without a connection the page stays and says "There is no connection now. Your choice will be sent when the connection is back."; it is sent at the browser's `online`.
- Without scripts the Update button beside the box sends it.
- The cart widget lists no applied cards and has no box.

Tests: `tests/checkout_store_credit_box_test.php`.

Related: docs/memory/designer/express-order-gift-card-box.md, docs/memory/commerce/store-credit-checkout.md
