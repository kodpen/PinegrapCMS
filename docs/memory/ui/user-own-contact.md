---
name: user-own-contact
description: "Give this account its own contact" on Edit User and POST /users/{id}/own-contact: when it is offered, who may, what stays with the old contact, the new contact's opt-in, the log line
module: user_own_contact
---

## When is it offered?
- In Edit User's "Connected records" card, only while the account's contact is another account's too (`pg_user_shared_contact()`); the card names the other accounts.
- No door makes such a pair any more (`user-screens-refused-save.md`).

## Who may?
- Whoever may edit that user and may create a contact (`validate_contacts_access()`), asked at the POST before anything is saved.
- The API: an administrator's application with `users:write` and `customers:write`, for the rows it may write (`api/api-users-write.md`). 409 `customer_not_shared` where no other account has the contact. It is an action of its own: `customer_id` is never written on an account that exists.

## What happens?
- `pg_user_own_contact_give()`: a new contact with the account's e-mail address, as Create Contact on this screen makes it, and the account linked to it. The panel saves the form first and then opens the new contact, whose name staff fill in.
- The question names both sides: the membership (member ID and end date) and every counter sale of the contact stay with the old contact; with an ERP account on it, the new contact starts without one.
- Points, store credit, folder access and course progress are the account's own rows and do not move. No order is rewritten, no mail is sent.
- Which account holds the counter sales afterwards follows from the one rule (`commerce/order-access-contact.md`).
- One request at a time a contact (`GET_LOCK`): two accounts leaving it together cannot leave it with none.

## Which opt-in does the new contact start with?
- `pg_user_contact_make()`, one write with Create Contact on this screen: "Not asked yet" (`pg_contact_form_address_refused()`, `pg_contact_form_new_opt_in_keep()`): a refusal of the address comes along and reaches its other contacts, a yes is never made up (`core/create-contact-opt-in.md`).

## What is logged?
- One Site Log line with the account, the contact it left and the contact made; through the API also the application. The audit trail has the contact's create line and the user's update line; `customer.created` is announced, by the API `user.updated` too.

Tests: `tests/user_own_contact_test.php` (SQLite).
