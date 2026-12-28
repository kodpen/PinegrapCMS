---
name: customer-address-changes-hunt
description: Bug hunt of a customer who changes their e-mail address, name and phone (2026-12-25, #20763): what the account has not finished takes the new details; what read clean, what was left
module: contact_details_moved
---

## What was fixed?
- A member's waiting back-in-stock notice kept the old address and was sent there. `pg_email_move_bookings()` moves it with the coming bookings.
- E-mail Preferences and the affiliate sign-up changed the account's address without a line in the audit log; the contact had one. Both write a `user` line with source `site` ([[audit-trail-writers]]).
- A username that is the address in other letter case stayed the old address after the change. It is compared with `pg_email_address_matches()`.
- The text reminder of a coming booking and a waiting back-in-stock text went to the old phone number.
- A cart begun before the change brought the old details back: the checkout fills its form from the cart first, then writes the form to the contact, so the receipt and the contact had the old address, name and phone again.

## When does a coming booking take the new name?
- When its name is the contact's old name to the letter, as the booking form fills it in: both parts, in the order of the site's country (`pg_booking_name_moved()`). One made for somebody else keeps its own; an emptied name is no change.
- Held, requested and confirmed bookings that have not ended, of the accounts whose contact it is. A message already sent is not sent again.

## What takes a contact's new details, and where?
- `pg_contact_details_moved($contact_id, $before)` (`includes/fn/contact_details_moved.php`), called after the write by My Account Profile, Edit Contact, the Contacts list, the `/customers` API and the Workspace.
- The accounts whose contact it is: unfinished carts take address, name and phone; coming bookings take the name and the phone, waiting back-in-stock requests the phone. An account's own new address reaches them through `pg_email_move_bookings()`.
- Only a detail that is the old one is replaced. A cart, booking or request made with somebody else's details keeps them; the name of a cart moves only when both its parts are the old ones.
- A number still kept in another box of the contact, or only taken out, is no change. A back-in-stock request whose new number cannot be texted is sent by e-mail.
- A cart whose payment has started keeps its details, refused ones too. `pg_order_under_payment()` is not called: its answer can complete the order and make gift cards, which a change of address must not (`test_api_sign_in_gift_cards_…` finds such a path).
- A new screen that writes a contact's name, address or phone calls it as well. Imports and the checkout do not: an import may hold older data, and the checkout's phone belongs to one order.

## What read clean?
- Issued orders, receipts and Accounting papers keep the old name and address; the next order starts with the contact's new ones.
- Gift cards sent earlier stay at the address they were sent to; subscriptions, volunteers, the membership's activation and the cart reminder read the contact when they send.
- The opt-out follows to the new address, a pending reset link ends, and waiting campaign e-mails move ([[email-address-moved]]).
- The Users list, Edit User, the API and the Workspace already wrote the account's audit line.
- An Accounting account does not follow the contact by itself (decided).

## What was left?
- `customer.updated` and `user.updated` are sent for changes made through the API only, as defined.
- Not walked: course mails, event tickets, push, the consent for a text to a new number, Undo in the Workspace.
- Walked since: The import by address: `core/site-walks-left-untried-hunt.md`.

Tests: `tests/contact_details_moved_test.php`, `tests/member_account_change_test.php`, `tests/email_address_moved_test.php`.
