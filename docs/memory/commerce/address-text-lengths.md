---
name: address-text-lengths
description: How long a name, address or phone may be on the checkout, the address book and the profile, who checks it, and what a marketplace address longer than 50 characters does
module: address_lengths
---

## How long may an address's texts be?
- `pg_address_text_fields()` (`includes/fn/address_lengths.php`): 50 characters each, Address 1 and Address 2 what `pg_address_line_length()` says ([[address-line-widths-step]]), e-mail and tax office 100, `business_zip_code` 10: the widths of `orders.billing_*`, `ship_tos`, `address_book` and `contacts`.
- `pg_address_text_field($name)` finds the width by the posted name: bare, or behind `billing_`, `business_`, `shipping_` or `shipping_<recipient>_`; null for any other control.

## Who checks it?
- The box: the classic screens write `maxlength` themselves and read `pg_address_line_length()` for an address line; a designed form gets it from `pg_address_lengths_tree_stamp()`, called for the express order in `_eo_apply_field_bindings()` and for billing, shipping, address book, profile and affiliate sign-up in `pg_sa_address_labels()`. A shorter length the design set is kept, but for 50 on an address line: the ready-made cards wrote it into every saved design.
- The save: `pg_address_liveform_lengths()` in `express_order.php`, `billing_information.php`, `shipping_address_and_arrival.php`, `pg_address_book_check()` (`includes/fn/address_book.php`, for the address book screen and the storefront API), `my_account_profile.php` and `affiliate_sign_up_form.php` (`pg_aff_text_lengths()`) marks the field ("{var:1} can be at most {var:2} characters long.") and the page comes back with what was typed.
- It also tidies a British postcode (`pg_address_postcode_tidy()`, #23193); another stays.
- Never on the way back from a payment gateway (`$is_gateway_return`): the payment may be taken already.
- It is asked after the required fields of each door, and once more in `submit_order()` for an express order's billing fields: `validate_required_field()` takes back a filled field's error, so a longer text went through cut (#21135).
- Phone numbers: [[phone-number-that-can-exist]].
- `pg_address_book_writable()` copies no address into the address book whose text would be cut.
- `orders.billing_zip_code` holds 50, the contact's 10: `pg_checkout_contact_postcode()` writes a longer one without its spaces, else none, never a part of it.

## What was the symptom?
- A designed checkout drew its boxes without a length: a street was stored without its number and nobody was told.

## What happens to a marketplace address over 50 characters?
- `mp_order_address_lines()` (`includes/api/outbound/orders.php`): the first line goes on in Address 2, cut between two words, in front of what the marketplace sent there (Trendyol and n11 send the whole street in one line). The order's billing address, the recipient and the contact are written the same way.
- More than both lines hold: the delivery address is written whole to the site log (the activity log). Not to the package's note (`last_error`): a note takes the package out of the shipment report.

## What is left?
- Still 50 (#17946): the marketplace split (`mp_order_address_lines()`), the Site API's contact fields (`includes/api/schema.php`), the Workspace's contact change (`includes/workspace/changes.php`) and the 50 the designer's cards write.

## What does a carrier or a payment service with a shorter limit do?
- The whole address goes out or nothing does: `pg_address_carrier_limit_error()` tells the shop before the call. Basit Kargo 200, Aras 250 (the driver's own number), Shippo 121 + 100 in two lines (`pg_address_lines_fit()` moves the rest to the second), PayTR 400 (the payment is refused with a sentence).
- Kargonomi takes 512. Sendcloud, Geliver, iyzico and ShipWorks state no limit.

Tests: `tests/address_lengths_test.php`, `tests/address_book_save_test.php`, `tests/marketplace_orders_test.php`.

Related: docs/memory/commerce/address-autocomplete-mahalle.md, docs/memory/commerce/marketplace-order-import.md, docs/memory/ui/name-length-refusal.md
