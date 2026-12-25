---
name: express-order-code-with-purchase
description: Express Order and order preview: an offer, affiliate or gift card code typed and sent with the purchase button is taken first and the page shown again (#18837, #18855); which pages have the boxes
module: widgets_express_order
---

## What happens to a code typed and sent with "Complete Order"? (#18837)
- `express_order.php` reads the Special Offer Code box only on an update. A purchase whose box differs from `orders.special_offer_code` (`pg_express_order_code_changed()`, pure) is taken as an update: the page comes back with the new total, and the order is placed by the next press.
- A code that is taken, or a box that was emptied (which clears the order's code), says "Your offer code has been updated. Please review the new total and submit the order again."
- A refused code gets only the words the Update button gives ("could not be found" / "is not available at this time"); the order's code goes back into the box, so the next press places the order with it.
- Case and outer spaces make no difference (`pg_offer_codes_same()`): "yaz" over a stored "YAZ" is the same code and the order goes on. A page without the box posts nothing and is left alone, and so is the way back from a payment service.
- Before, the order was placed without the code and nobody was told: no offer for the customer, no commission for the affiliate.

## What does the widget's offer code box show?
- Always the code the order holds (`_eo_prefill_offer_code()`), whatever an earlier submit left in the session: a posted box is written to the order, and the cart, an offer link (`?o=`) or an affiliate link can change it later. A code emptied by hand stays away.
- Before, a code applied in the cart was not in the box: the first "Complete Order" read the empty box as the code taken out, and the second ordered at the full price. The classic page fills its box from the order and clears its form after each drawing.

## What happens to a gift card code typed and sent with the purchase button? (#18855)
- A gift card box that is not empty holds the purchase back (`pg_checkout_gift_card_typed()`, pure): the card is taken as Update takes it, the box is emptied, and the page says "Your gift card has been applied. Please review the new total and submit the order again."
- A refused card gets only the words Update gives (not found, expired, no balance, already applied, only gift cards in the order). A code that was not found stays in the box and holds the next press back too, until it is corrected or taken out.
- With gift cards switched off, without the box, on a list posted for it and on the way back from a payment service nothing is held back.
- Asked before the offer code, so a card and a code sent together are both taken.
- Order preview does the same (`order_preview.php`): its purchase button with a typed code acts as its own "Apply" button, and the chosen payment method and the other fields stay as sent.
- Before, the order was charged in full, the card kept its balance and nobody was told.

## Which other pages have the offer code box?
- Classic cart (`shopping_cart.php`): the box is read on Checkout as on Update, so nothing is lost.
- Designer cart: the box is a form of its own (`submit_special_offer_code`), so "Checkout" does not send a code that was typed and not applied. Not changed here: the form is drawn in `includes/fn/widgets_cart.php`.
- Order preview: no offer code box.

Tests: `tests/express_order_code_submit_test.php`, `tests/checkout_gift_card_submit_test.php`.

Related: docs/memory/designer/express-order-gift-card-box.md, docs/memory/commerce/cart-offer-code-refused.md, docs/memory/commerce/express-order-method-and-quantities.md
