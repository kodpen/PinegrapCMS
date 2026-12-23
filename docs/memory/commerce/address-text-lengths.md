---
name: address-text-lengths
description: How long a name, address or phone may be on the checkout, the address book and the profile, who checks it, and what a marketplace address longer than 50 characters does
module: address_lengths
---

## How long may an address's texts be?
- `pg_address_text_fields()` (`includes/fn/address_lengths.php`): 50 characters each, Address 1 and Address 2 what `pg_address_line_length()` says ([[address-line-widths-step]]), e-mail and tax office 100, `business_zip_code` 10: the widths of `orders.billing_*`, `ship_tos`, `address_book` and `contacts`. Letters, not bytes.
- `pg_address_text_field($name)` finds the width by the posted name: bare, or behind `billing_`, `business_`, `shipping_` or `shipping_<recipient>_`; null for any other control.

## Who checks it?
- The box: the classic screens write `maxlength` themselves, still 50 for an address line; a designed form gets it from `pg_address_lengths_tree_stamp()`, called for the express order in `_eo_apply_field_bindings()` and for billing, shipping, address book, profile and affiliate sign-up in `pg_sa_address_labels()`. A shorter length the design set is kept.
- The save: `pg_address_liveform_lengths()` in `express_order.php`, `billing_information.php`, `shipping_address_and_arrival.php`, `update_address_book.php` and `my_account_profile.php` marks the field ("{var:1} can be at most {var:2} characters long.") and the page comes back with what was typed.
- Never on the way back from a payment gateway (`$is_gateway_return`): the payment may be taken already.
- `pg_address_book_writable()` copies no address into the address book whose text would be cut.

## What was the symptom?
- A designed checkout drew its boxes without a length: "Atatürk Mahallesi Cumhuriyet Caddesi Gül Apartmanı No:123 Kat:4 Daire:17" was stored up to "Apartmanı" and the order went through; nobody was told the door number was gone.

## What happens to a marketplace address over 50 characters?
- `mp_order_address_lines()` (`includes/api/outbound/orders.php`): the first line goes on in Address 2, cut between two words, in front of what the marketplace sent there (Trendyol and n11 send the whole street in one line). The order's billing address, the recipient and the contact are written the same way. Before, each line was cut on its own.
- More than both lines hold: the delivery address is written whole to the site log (the activity log). Not to the package's note (`last_error`): a note takes the package out of the shipment report.

## What is left?
- The columns hold 255 characters; the classic boxes, the Site API, the marketplace split and the autocomplete still stop at 50 (#17946).

Tests: `tests/address_lengths_test.php`, `tests/address_book_save_test.php`, `tests/marketplace_orders_test.php`.

Related: docs/memory/commerce/address-autocomplete-mahalle.md, docs/memory/commerce/marketplace-order-import.md, docs/memory/ui/name-length-refusal.md
