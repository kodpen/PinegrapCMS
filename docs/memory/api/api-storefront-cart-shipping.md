---
name: api-storefront-cart-shipping
description: Shipping a cart over the storefront API: the methods for an address (GET /storefront/cart/shipping-methods), the choice (POST /storefront/cart/shipping), the requested arrival date, several recipients
module: ship_to_choice
---

## Which code finds and writes the method?
- `get_shipping_methods()` and `check_shipping_method()` (`shipping.php`), as the checkout. The write is `pg_ship_to_choice_write()` (`includes/fn/ship_to_choice.php`), shared with `express_order.php`, then `update_shipping_cost_for_ship_to()`.
- `pg_ship_to_address_needs()` says whether a country asks for a state and a zip code; both doors ask it.
- Handlers: `includes/api/resources/storefront_cart_shipping.php`. The scope of the list is `storefront:read`, of the choice `storefront:cart`; both need the cart's or the customer's token.

## Which address is used?
- The list takes one in the query, or the recipient's own when no `country` is sent. The choice takes a whole address and writes it with the method.
- The tax in `totals` follows the recipients' addresses at once (`pg_cart_tax_lines_today()`); `tax_estimated` stays true until the checkout's tax pass.
- A state is taken by its code or name and kept as the code; one the store does not list for a country whose states it lists is 422 `state`, here and for the bill (`api_storefront_cart_state()`): it would be taxed and shipped as the whole country is.

## What if the cart goes to several recipients?
- The API adds every product for the buyer. A cart filled on the website may have more: each is in `recipients[]`, and `recipient_id` is then required (422).

## What is refused?
- 409 `address_undeliverable` (no method, or a product that may not go there, named), 409 `shipping_method_unavailable` (does not serve the address, or no live rate now), 409 `nothing_to_ship`.

## How is a requested arrival date sent?
- `arrival_date_id` with both calls, and `arrival_date` (YYYY-MM-DD) for one that takes any day; the checkout lists the ones offered (`api-storefront-checkout.md`). `pg_arrival_dates_offered()` and `pg_arrival_date_choice()` check it for `express_order.php` too.
- 422 for one that is not offered, a day that is over or after its last day; 409 `arrival_date_unavailable` when no method arrives by then.
- Without it the choice still stands and the recipient has no date, which the checkout lists as missing where the store offers any. The base install ships two enabled ones (AT-ONCE, SDATE), so most stores ask.

## What is not asked?
- The address check of the US postal service and the page's custom shipping form.
- Nothing is copied into the customer's address book.
- The salutation, the district and the address type. What a recipient has of them from the website stays only for the same person and the same place (`api_storefront_cart_address_kept()`), else it would go on another address's label (#22535).

## Tests?
- `tests/api_storefront_cart_test.php` (answers and routes), `tests/storefront_cart_totals_test.php` (two addresses), `tests/ship_to_choice_test.php` (the write).

Related: docs/memory/api/api-storefront-cart.md, docs/memory/commerce/shipping-rate-paths.md
