---
name: checkout-account-name
description: The name a signed-in buyer's shipping address starts with when their address book is empty: First Name and Last Name of the account's contact, pg_checkout_account_name(), and what goes before it
module: cart_sign_in
---

## Which name does a shipping form start with when the address book has no entry?
- First Name and Last Name of the account's contact, for a signed-in buyer's own recipient ("myself" in any language, `pg_own_recipient_is()`). `pg_checkout_account_name()` (`includes/fn/cart_sign_in.php`) is the one rule.

## What goes before it?
- A value typed into either field, also one that was emptied: the form keeps what is in its session.
- The address book entry, or the order's own recipient, as `guest-typed-address.md` says: one of the two names there is enough, the pair is never mixed from two people.
- Another person's billing name on the order: an order billed to somebody else keeps both fields empty. The account's own name there (compared with `pg_list_search_fold()`) stops nothing.
- A recipient with another name is somebody else: both fields stay empty. So do they while a member of staff works as the customer.

## Who reads it?
- The Shipping Address widget (`_pg_sa_start_values()`) and the Express Order widget (`_eo_prefill_shipping_fields()`).
- The classic pages, `get_shipping_address_and_arrival.php` and `get_express_order.php` (issue #19298), through the same `pg_checkout_account_name_read()`.

## Does a name emptied on the classic Express Order page come back?
- No. That page writes its fields again at every draw until the form is sent, and once more after a product is added by its quick add form. `pg_checkout_account_name_offer()` notes in the session (`ecommerce` > `account_names` by recipient) that the name was offered, `pg_checkout_account_name_sent()` that it was sent back empty: from then on it is not offered.
- An address book entry is not covered by the note: it is written again after a quick add, as before.
- The classic shipping step needs no note: a refused form keeps what was sent, and an address without a name does not pass.
- The billing address needs nothing: every billing form already falls back from the order to the contact, field by field.

## What was the symptom?
- An account made with a name and no saved address: the checkout filled in the e-mail address and left First Name and Last Name of the shipping address empty.

Test: `tests/checkout_account_name_test.php`.

Related: docs/memory/commerce/guest-typed-address.md, docs/memory/commerce/address-book-save.md, docs/memory/commerce/cart-own-recipient.md
