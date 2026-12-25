---
name: offer-codes-hunt
description: Bug hunt of offer codes and key codes at the cart and checkout (2026-12-17): a link's code on the designer cart, competing codes by case, what read clean, what was left
module: ecommerce
---

## Which area and files?
- The Special Offer Code box (classic cart, designer cart), the session code of an `?o=` / `?a=` link, `get_offer_code_for_special_offer_code()`, `apply_offers_to_cart()`, `validate_offer()`, `get_best_offer_id()`, the submit's offer check, key code use. Test `tests/offer_codes_hunt_test.php`.

## How does a link's code reach the order?
- `get_page.php` keeps `?o=` (or an affiliate's or referral link's code) in `$_SESSION['ecommerce']['special_offer_code']`. Every cart view calls `pg_cart_take_session_offer_code()` before `apply_offers_to_cart()`: `get_shopping_cart.php`, `get_express_order.php` and the designer's cart and express order widgets (`widgets_cart.php`).
- `pg_session_offer_code_step()` (pure): no order yet keeps the code in the session; a code one of whose offers runs today is written; one whose offer has not begun waits (`offer-link-before-start.md`); any other is dropped without touching the order's code.
- Before: the widgets never wrote it, so on a designer site a link's offer, an affiliate's group offer and a referral friend's offer were never applied. The classic pages asked only `get_offer_code_for_special_offer_code()`, so a link to an ended offer replaced the applied code and the checkout stopped on "not available at this time" (as #9069 was for a typed code).
- `get_page.php` reads `o` and `a` through `pg_request_single_values()`: `o[]=x` reached `trim()` and stopped the page with a TypeError.

## How are competing offers told apart?
- Offers that share a code and apply only the best one are found by comparing neighbours of `ORDER BY offers.code`. MySQL matches codes without case or trailing spaces (`utf8mb4_unicode_ci`); PHP's `==` did not, so "YAZ" and "yaz" were both applied and their discounts added up, and "10" / "1e1" were taken for one code (loose numeric `==`) and the second offer dropped.
- Now `pg_offer_codes_same()` / `pg_offer_code_key()` (lower case, trailing spaces off, `===`) in `apply_offers_to_cart()`, `get_best_offer_id()` and `get_discounted_product_prices()`. Accent folding of the collation is not copied.

## What read clean?
- Typed code refusal on the classic and designer carts (#9069), escaping of codes in notices, CSRF on `cart_action.php` and `shopping_cart.php`.
- `validate_offer()` checks status and dates in its query; gift lines are re-checked each pass; the order discount is chosen after the loop and capped at today's charge.
- The submit's offer check (`pg_order_offer_use_check()`): locks, usage limits, a used single-use key code or an expired key code for an offer that needs a code.
- Key code create, edit, list quick edit and import checks (50 characters, an offer's own code, dates).

## What was left?
- `pg_order_key_code()` reads the first `key_codes` row of a code with no order; a code with rows for several offers (affiliate flows) may lock or use up the row of another offer. Rare; no fault seen.
- A single-use key code on a payment that completes on a later request is still open (offer-use-at-submit.md).

Related: docs/memory/commerce/offer-link-before-start.md, docs/memory/commerce/affiliate-link-offer-code.md, docs/memory/commerce/cart-offer-code-refused.md, docs/memory/commerce/offer-use-at-submit.md
