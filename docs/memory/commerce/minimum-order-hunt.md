---
name: minimum-order-hunt
description: Bug hunt of a contact group's minimum order at checkout (2026-12-18): the express order page now warns, the cart warning is added once; what read clean and what was left
module: minimum_order
---

## What was fixed?
- Express order page (designer widget in `includes/fn/widgets_cart.php`, classic `get_express_order.php`): a signed-in customer below their group's minimum saw no warning; the page is the cart and checkout in one, so they filled the whole form and met only the refusal. It now shows the cart's warning above the form (`pg_minimum_order_warn()`), after the price and offer refresh.
- The express order widget printed no warnings at all without a "PHP Messages" node (errors section and plain layout): `$warnings_html` is drawn and cleared with the errors and notices (`liveform::clear_warnings()`). The classic page's system layout prints `get_warnings()`.
- Cart widget: a render whose messages are held back (the designer's Preview) left the warning in the session; the next cart view showed it twice. It is added only when not already pending (`pg_minimum_order_add_warning_once()`).

## What read clean?
- Just under and at the amount: integer minor units, `round()`, equal passes; the missing amount shown rounds up, never 0.00.
- The amount: `get_order_subtotal()` of active lines, offer-lowered line prices, a free item at 0, a bundle and a gift card bought as lines, as the cart's Subtotal; order discount, store credit, gift card applied, tax and shipping kept out (decision, `minimum-order.md`).
- Two groups: the highest; a group's amount changed or removed, or the customer taken out of a group, is read again on every render and at submit.
- Another currency on the site: minimum through `pg_visitor_money()`; a market cart judged in its own currency.
- Guest signing in during checkout: the check reads the contact at submit, so the signed-in customer's groups apply.
- Saved cart, reorder link, cart quote and quick add all fill the cart and reach the one refusal in `submit_order.php`; a payment's return is not refused. POST /orders is a staff counter sale and has no minimum.
- The group API delete removes the minimum (#13836).

## What was left, and why?
- Order preview page shows no warning before the refusal: the customer passed the cart that warns; not a fault on its own.
- The API neither reads nor sets a group's minimum: a feature, not a fault.
- `submit_order.php` was not touched: an open PR held it; its check read clean.
- Staff ghosting a customer is not held to the minimum: decided (`minimum-order.md`).
