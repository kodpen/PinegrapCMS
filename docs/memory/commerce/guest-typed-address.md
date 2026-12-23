---
name: guest-typed-address
description: The shipping address a guest typed for an order stays in the checkout's forms after the sign-in (#18208): pg_checkout_saved_address(), the note in the session, when the address book is used again
module: cart_sign_in
---

## Which address does a shipping form start with?
- `pg_checkout_saved_address()` (`includes/fn/cart_sign_in.php`) is the one rule: a signed-in customer's address book entry of the recipient's name, or null for the recipient's own (`ship_tos`).
- It answers null while the address was typed as a guest before the sign-in and the entry is still the one of that moment. A submitted step or an edit in the address book changes the entry, and it is used again. An address typed while signed in gives way to the entry, except a present sent to somebody else (`address-book-save.md`).
- Values already in the form's session go first. At sign-in, the personal fields kept in the checkout form and on the order are cleared when the order's e-mail is not the account's (`pg_guest_order_forget_person()`: billing details, recipients' addresses, custom form answers; the recipient is incomplete until its method is chosen again). Lines, gift cards, the offer code and arrival dates stay.
- With no e-mail on one of the two, or an order that was the account's before, everything stays.

## Who reads it?
- The classic shipping step (`get_shipping_address_and_arrival.php`), the classic express order page (`get_express_order.php`), the Shipping Address widget (`_pg_sa_start_values()`), the Express Order widget (`_eo_prefill_shipping_fields()`).

## What is noted, and when?
- `connect_user_to_order()`, when the order joins the account: `pg_guest_addresses_note()` writes `$_SESSION['ecommerce']['guest_addresses']` (order, account, recipient => short form of the saved address). A recipient without a street line is not noted.
- Not noted: an order whose billing e-mail is not the account's; an address that came with a cart opened through its link (`pg_guest_addresses_from_link()`, from `pg_cart_link_take_over()`).

## What was the symptom? (#18208)
- The form showed the older saved address after the sign-in, and the order went there without a word.

Test: `tests/guest_typed_address_test.php`.

Related: docs/memory/commerce/address-book-save.md, docs/memory/commerce/sign-in-half-way-hunt.md, docs/memory/commerce/cart-link-order-owner.md
