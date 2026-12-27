---
name: checkout-contact-card-update
description: What a checkout writes on the contact card: the "Update my contact info" box, tax fields only when on the form, a typed tax number or phone filling an empty card
---

## When does a checkout update the contact card?
- Three handlers do it: `express_order.php`, `billing_information.php` and `submit_order.php` (order preview with billing), all through `pg_checkout_contact_write()` (`includes/fn/checkout_contact.php`).
- The whole billing block goes on the card when the visitor is not signed in, is ghosting, or is signed in and left "Update my contact info with this billing info" (`update_contact`) ticked. Unticked is remembered in `$_SESSION['software']['update_contact'] = false`.
- A layout without the box posts nothing for it, so a signed-in customer's card is not updated there either (the express order `/odeme` layout on dev has no box).
- Except a card that names nobody (`pg_checkout_card_names_nobody()`: no name, company, e-mail, address): without the box (`update_contact_displayed` = `false`) it takes the block once the billing data has no error, and keeps the phone, fax, tax number and lead source it has. Symptom before (#22025): a signed-in buyer without a contact got one with only the phone, shown as "?" in All Contacts.
- The marketing boxes are not part of the block: their answers are written either way (`core/checkout-consent-always-kept.md`).
- Tax number and tax office are written only when the form had them (`field_in_session()`): a layout without them never clears the card's.

## What happens to the tax number when the card is not updated?
- The order keeps the typed number itself (`order-own-tax-number.md`); the card takes it for the customer's next order.
- Since #943 the handlers' "not updated" branch calls `pg_checkout_fill_contact_tax()` (`includes/fn/contacts.php`): a card with an empty `tax_number` takes the typed number and, when one was typed, the tax office; a card that already names a number keeps it. The decision is the pure `pg_checkout_contact_tax_fill()` (separators removed as on the express order screen, values cut to the column widths 20 / 100); the UPDATE repeats `tax_number = ''`.
- Owner decision (2026-10-20): an empty card is filled; a card with a number is left.

## What happens to the phone when the card is not updated?
- Architect (2026-12-24): a card without a phone takes the one typed at the checkout; a card that names one keeps it, whatever was typed. Where the layout drew the box and the buyer left it unticked, nothing is written: the box is the buyer's answer.
- Symptom before: a layout without the box asked a signed-in buyer for the required phone again on every order.
- Pure decision `pg_checkout_contact_phone_fill()`, writer `pg_checkout_fill_contact_phone()` (`includes/fn/contacts.php`): `business_phone`, cut to 50; the UPDATE repeats the empty test, NULL included.

## How does a handler know the layout had no box?
- `field_in_session('update_contact')` is false both for an unticked box and for one never drawn, so the form posts a hidden `update_contact_displayed` (`true` / `false`) beside `opt_in_displayed`. Only `false` fills the phone; a form without the marker writes nothing.
- A custom or template layout: `pg_checkout_update_contact_marker()` reads the rendered HTML (`includes/fn/contact_unasked.php`). A designed checkout: `_eo_tree_asks_opt_in($tree, 'update_contact')`. The built-in forms always draw the box for a signed-in buyer and post no marker.

## Does a new number on the card reach the order's invoice?
- No: the card never changes an ERP account that already exists, and the invoice carries the account's number. When the order goes by another number, the automatic invoice is held and the order screen shows both (chosen 2026-10-23 in #1307, erp/erp-order-tax-number-difference.md).

## Which test covers it?
- `tests/checkout_contact_tax_test.php`, `tests/checkout_contact_phone_test.php`.
