---
name: address-book-save
description: When a shipping step copies an address into the customer's address book, why a present to somebody else leaves their own ("myself") entry, and how an edit reaches an open order
module: shipping
---

## Which paths write the address book?
- The address book screen and its widget (`update_address_book.php`), the classic shipping step (`shipping_address_and_arrival.php`, the shipping address widget posts there too), the express order (`express_order.php`, classic page and designer widget) and the order's completion with auto-registration (`pg_order_complete_ship_dates()`: only a name the account does not hold yet).
- A recipient is matched by account and ship to name; a ghosting operator writes nothing.

## When does a shipping step copy the address?
- Only a whole address: first and last name, address 1, city and country, the state and the zip code when the country asks for them (`pg_address_book_writable()` in `includes/fn/shipping.php`, the address book screen's own rule).
- The classic step also waits for a form without errors. The express order saves its recipients on every update, before any field is required, so the rule is all it asks.
- Before the bug hunt of customer accounts, a refused classic step, or an express order update with a half-typed recipient, overwrote the saved address with the broken one.

## May somebody else's address replace the customer's own entry?
- No. Architect (2026-12-23): only for the customer's own recipient (`pg_own_recipient_is()`), a typed first or last name that differs from the entry's leaves the entry as it is. An entry under another recipient's name is updated as before. Reason: a customer who sent a present without choosing a recipient name found the other person's address as their own at the next order.
- No own entry yet: the typed name is compared with the account's own (its contact's first and last name). Both filled and different: no entry is made. An account without a full name writes as before.
- Case, blanks at the ends and İ/I/ı/i do not count (`pg_list_search_fold()`), so "AYŞE YILMAZ " is Ayşe Yılmaz. A name the saved entry leaves empty differs from nothing.
- The order goes to the typed address in every case and the customer sees no warning. The rule is `pg_address_book_own_left()` in `includes/fn/shipping.php`; both steps and the completion (`order-completion-own-address.md`) call it.

## Which address does that order's form show when it is opened again?
- The order's typed one, not the entry: `pg_checkout_saved_address()` answers null for the customer's own recipient while the order's recipient carries another person's name. Otherwise the second post would send the present to the customer's own home. It is read from the order, so it holds in a later session too.
- Not for an address that came with a cart opened through its link: whoever built the cart typed it, and the visitor's own entry is shown.

## Does an address book edit reach an open order?
- Not by itself: the order's recipient (`ship_tos`) keeps what was posted. The next time a shipping form is drawn without typed values, it is filled from the address book row of the same name (classic step, express order, shipping address widget), so the customer sees and posts the edited address. An address typed as a guest before the sign-in goes first (`guest-typed-address.md`).
- The district lives on the recipient only (the address book has none) and is taken from the order's recipient.
- A renamed or removed address book row stays in the session's ship to pick list until the session ends; picking it gives an empty form.

Tests: `tests/address_book_save_test.php`, `tests/address_book_own_entry_test.php`.

Related: docs/memory/commerce/express-order-notes-address-book.md, docs/memory/commerce/guest-typed-address.md, docs/memory/commerce/cart-own-recipient.md
