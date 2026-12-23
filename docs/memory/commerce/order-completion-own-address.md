---
name: order-completion-own-address
description: Which recipients an order completed with auto-registration saves into the account's address book, and why a guest's present under the own recipient ("myself") is left out
module: order_completion
---

## Which addresses does the completion save for the account it made or found?
- `pg_order_complete_ship_dates()` writes every recipient of the order for a new account, and for a found one only a name its address book does not hold yet.
- Not the customer's own recipient when it carries somebody else's name: a guest sent a present without choosing a recipient, and it became the new account's own address (#18780).

## How is somebody else's name told?
- By the shipping steps' rule, `pg_address_book_own_left()` (`address-book-save.md`), with the first and last name of the account's contact. An account without a full name gets the address as before.
- The name is read by the order's account. `pg_address_book_account_name()` reads the signed-in customer, and a payment service's request has none.

Tests: `tests/order_completion_settled_test.php`.

Related: docs/memory/commerce/address-book-save.md, docs/memory/commerce/order-completion-account.md
