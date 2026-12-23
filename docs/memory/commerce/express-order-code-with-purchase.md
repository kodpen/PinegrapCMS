---
name: express-order-code-with-purchase
description: Express Order: an offer or affiliate code typed and sent with the purchase button is taken as an update and the page shown again (#18837); which other pages have the box and what they do with it
module: widgets_express_order
---

## What happens to a code typed and sent with "Complete Order"? (#18837)
- `express_order.php` reads the Special Offer Code box only on an update. A purchase whose box differs from `orders.special_offer_code` (`pg_express_order_code_changed()`, pure) is taken as an update: the page comes back with the new total, and the order is placed by the next press.
- A code that is taken, or a box that was emptied (which clears the order's code), says "Your offer code has been updated. Please review the new total and submit the order again."
- A refused code gets only the words the Update button gives ("could not be found" / "is not available at this time"); the order's code goes back into the box, so the next press places the order with it.
- Case and outer spaces make no difference (`pg_offer_codes_same()`): "yaz" over a stored "YAZ" is the same code and the order goes on. A page without the box posts nothing and is left alone, and so is the way back from a payment service.
- Before, the order was placed without the code and nobody was told: no offer for the customer, no commission for the affiliate.

## Which other pages have the box?
- Classic cart (`shopping_cart.php`): the box is read on Checkout as on Update, so nothing is lost.
- Designer cart: the box is a form of its own (`submit_special_offer_code`), so "Checkout" does not send a code that was typed and not applied. Not changed here: the form is drawn in `includes/fn/widgets_cart.php`.
- Order preview: no offer code box.
- The gift card box of Express Order has the same fault (a card typed and sent with the purchase button is not applied): open, #18855.

Test: `tests/express_order_code_submit_test.php`.

Related: docs/memory/commerce/cart-offer-code-refused.md, docs/memory/commerce/express-order-method-and-quantities.md
