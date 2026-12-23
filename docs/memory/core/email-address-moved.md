---
name: email-address-moved
description: Bug hunt of a customer who changes their e-mail address (2026-12-22): opt-outs kept, one-click unsubscribe followed, coming bookings and waiting campaign e-mails moved; what read clean, what was left
module: email_address_moved
---

## What goes with a person whose address changes?
- `includes/fn/email_address_moved.php`, loaded with `require_once` by each save. Test: `tests/email_address_moved_test.php`.
- `pg_email_given($old, $new)`: another address, or one written into an empty box; letter case and spaces are no change.

## Does an unsubscribe hold for the new address?
- Yes. `pg_email_keep_opt_out()`: when any contact of the new address refused ([[new-contact-keeps-opt-out]]), all go off. Campaigns go to an address while one of its contacts is opted in.
- Before, Edit Contact and the Contacts list gave the address the moved contact's own status: a contact moved to an address that had unsubscribed switched its e-mails on again.
- A contact changed or made in the Workspace (`ws_change_contact_address_kept()`), one made by `POST /customers` without `opt_in` and the affiliate sign-up form keep it as well (#18333, #18334).
- A new contact's own yes goes to the whole address.
- A switch turned in the same save is an answer: Edit Contact gives it to the whole address, and a member's own yes on E-mail Preferences stands (`pg_email_opt_in_answered()`). A box that only stood ticked is no yes; `consent_log` gets none.

## What does the unsubscribe button of an old mail do?
- `pg_email_unsubscribe_addresses()`: with no contact left on the address, the one-click POST follows the contacts that moved off it, read from `audit_log`, to the address they have now. Before, it answered "Unsubscribed" and changed nothing.
- Only lines with source `site` are followed (E-mail Preferences, the confirmation link, checkout, the affiliate sign-up). An address staff corrected may have been a stranger's.

## Which address do later e-mails go to?
- Bookings: `pg_email_move_bookings()` gives an account's coming bookings made with its old address the new one (E-mail Preferences, the affiliate sign-up, Edit User, the Users list, the `/users` API, a user's address changed in the Workspace). One made with another address, a past one and a guest's stay.
- Campaigns not sent yet: `pg_email_move_waiting_mail()` moves the recipient row of a contact (Edit Contact, the Contacts list, the API's customers, the Workspace, the affiliate sign-up, E-mail Preferences and `pg_eap_confirm()`). Before, a commercial one was dropped silently and any other went to the old mailbox.
- Subscriptions, membership warnings and back-in-stock notices read the account's or contact's address at the send.

## What read clean?
- Orders, subscriptions, store credit, wish list, comments, courses and private folders are kept by user id.
- The reset and set password link ends and `user_email_verified_at` returns to 0 on every path (`reset-link-revoked-on-change.md`).
- The new address is refused when it is another account's e-mail or username, on every path.
- The confirmation link of a visitor not signed in; the consent log finds the person by account and contact id after the change.

## What does Undo of a Workspace change do?
- It gives the opt-in back only while nobody answered since: `workspace/workspace-contact-opt-in-undo.md`.

## What was left?
- An address changed on Edit User does not change the contact, nor the reverse: a question for the owner (`person-records-merge-proposal.md`).
- Orders keep the billing e-mail they were placed with, so their later e-mails go there.
- A satisfaction survey already queued goes to the address it was queued for.
- Not on this module yet: checkout writing the billing e-mail to the contact (#18244). MailChimp: an unsubscribe reaches the old address too, the member keeps it (`api/mailchimp-opt-out-moved-address.md`).

Related: docs/memory/core/edit-contact-opt-in-moved.md, docs/memory/core/reset-link-revoked-on-change.md, docs/memory/core/email-preferences-address-proof.md, docs/memory/core/person-records-merge-census-links.md
