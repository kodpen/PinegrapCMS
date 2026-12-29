---
name: address-places-not-offered
description: A country, state or address type no site form offers is refused in words on the checkout, My Account, the address book and the affiliate sign-up (pg_address_liveform_places())
module: address_places
---

## Which value is refused, and what does the visitor read?
- A country that is not in the site's countries: "The country is not one of the store's countries."
- A state that is none of its country's: "The state is not one of the country's states in the store." A state typed by its name is taken by its code. A country with no states here takes any text.
- An address type other than residential, business or empty: the database cut it to an empty one while the page said the address was saved.
- An empty field stays with the required checks, a list with the screen's own refusal, a field already marked keeps its first error.

## Who asks?
- `pg_address_liveform_places($liveform, $prefix)`: `billing_information.php`, `shipping_address_and_arrival.php`, `express_order.php` (billing and every recipient), `submit_order.php` (again, because a required check takes back the error of a filled field), `my_account_profile.php`, `update_address_book.php`, `affiliate_sign_up_form.php`.
- The storefront API does not: it has its own check, where a country kept from before blocks no other change.

## What was the symptom?
- A program sent a country no list offered: the order was placed with it, no tax or shipping zone matched and the sales contract printed it. The panel's order screens were not part of this.

## What does a refused checkout still write?
- The order's row and, on Express Order, the buyer's contact card keep what was typed, as with any refused submit; the next accepted one replaces it. The arrival step writes no refused type and `0000-00-00` for a date not chosen.

Related: docs/memory/commerce/address-text-lengths.md, docs/memory/core/site-forms-sent-hunt.md
