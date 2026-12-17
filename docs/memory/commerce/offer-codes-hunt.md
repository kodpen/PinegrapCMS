---
name: offer-codes-hunt
description: Bug hunt of offer codes and key codes at the cart and checkout and the order discounts they give: what was fixed, what read clean, what was left
module: ecommerce
---

## Which area and files?
- The Special Offer Code box (classic cart, designer cart), the session code of an `?o=` link, `get_offer_code_for_special_offer_code()`, `apply_offers_to_cart()`, `validate_offer()`, the submit's offer check and key code use.
