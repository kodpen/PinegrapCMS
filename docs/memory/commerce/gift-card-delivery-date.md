---
name: gift-card-delivery-date
description: A gift card's Delivery Date in the designed cart: a past or unreadable date is refused with the express order's sentence and stays in its box, today and blank send the card at once (#24328)
module: gift_card_recipients
---

## Which Delivery Date does a cart take?
- A date before today is refused: "Delivery Date may not contain a date in the past."; one that is no date: "Delivery Date must contain a valid date." The express order and the classic cart say the same.
- Today, like a blank box, means "send now" and is stored blank. Today is `date('Y-m-d')` in the site's time zone (`init.php`) at all three.
- Architect (2026-12-31): one rule for the cart and the express order; the typed date stays in the box and the rest of the cart is saved.

## What does the designed cart do with a refused date?
- `cart_action.php` asks `pg_gift_card_delivery_date_check()` (pure): the date to store, the refusal, what the box shows.
- The unit keeps the date it had; its e-mail, name and message, the line's other units and the other lines are saved.
- It is a form error: "Cart updated." is not said and Proceed to Checkout stays on the cart. The other buttons of the cart form (offer code, save for later) save the cards too and say it as well.
- The reason stands in the Messages node and right after the date box, which gets the red frame ([[widget-default-parts-cart-gift-card]]).
- A stored date that passed while the cart waited is refused the same way at the next press: the visitor chooses a new one or empties the box.

## What was the symptom?
- A date in the past, or "2027-02-31", was stored blank without a word, or as another day, and the card was sent as soon as the order was paid (2026.4.10 does the same).

## What is different at the other doors?
- The express order and the classic cart (`pg_gift_card_recipient_posted()`) refuse the date too, but store the unit's date blank beside the error.
- The Site API and the product page's order form take no delivery date; a form's payment writes none.

Tests: `tests/cart_gift_card_past_date_test.php`.

Related: docs/memory/commerce/gift-card-recipient-check.md, docs/memory/commerce/gift-card-order-expiry.md
