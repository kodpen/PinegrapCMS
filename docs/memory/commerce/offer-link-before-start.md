---
name: offer-link-before-start
description: A link's offer code (?o=) whose offer has not begun waits in the session beside the cart and goes onto the order when the offer runs; what ends the wait, what the shopper is told
module: ecommerce, cart_offer_code
---

## What happens to a link's code whose offer has not begun, when the visitor has a cart? (#19237)
- It waits: `pg_cart_take_session_offer_code()` moves it from `$_SESSION['ecommerce']['special_offer_code']` to `$_SESSION['ecommerce']['waiting_offer_code']` (code, order, the order's own code then). The first cart view on which one of its offers runs writes it to the order. Before, it was dropped without a word and the shopper paid the full price once the offer ran.
- It waits too while the offer is switched off and its last day has not passed: a sale of one hour is switched on by hand (`one-hour-sale-hunt.md`).
- `pg_offers_state()` (pure) names where a code's offers stand: `running`, `coming` (on, starts later), `off`, `ended`, or '' for no offer. Days are the site's time zone's (`init.php` sets PHP's and MySQL's).

## What ends the wait?
- The offer ended, was deleted, or its key code was switched off or expired: dropped.
- Another code taken after the link, typed or from a second link: the later choice stays and the waiting code goes. A code that was on the order before the link does not end it.
- One code waits at a time: a later link whose offer has not begun either takes its place. A later link to an ended offer changes nothing.
- The waiting code is written over an applied code only if it gives this cart something; while its conditions are not met and the applied code runs, it goes on waiting.
- Another cart of the same visit (a cart link, the next cart after an order) starts from that cart's own code.
- It lives as long as the visit (the session). Another device or a new session needs the link again; the order holds nothing of it.

## What is the shopper told?
- Once per code, as a notice on the cart or Express Order: "The offer code … cannot be used yet. It starts on …". Only for an offer that is switched on and has a start date ahead. The offer's message is not shown, only the code the visitor brought.
- Nothing for a switched-off, ended or unknown code: the shop keeps those to itself.

Test: `tests/offer_link_before_start_test.php`, `tests/offer_codes_hunt_test.php`.

Related: docs/memory/commerce/offer-codes-hunt.md, docs/memory/commerce/cart-offer-code-refused.md, docs/memory/commerce/affiliate-link-offer-code.md
