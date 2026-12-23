---
name: new-contact-keeps-opt-out
description: Every place that adds a contact and the opt-in it starts with: 0 where nobody was asked (Create Contact on Edit User, name form, E-mail Preferences), else the opt-out of the address kept
module: email_address_moved
---

## Why is this looked at?
- The column `contacts.opt_in` defaults to 1. A campaign goes to an address while one of its contacts is opted in, so a contact added with the column's default for an address that had unsubscribed was mailed again.

## What does a new contact do?
- Where nobody was asked it starts at 0, written by the INSERT with `pg_consent_contact_opt_in(false, true, 0)`; the other contacts of the address are not written. So do the Create Contact button on Edit User (`edit_user.php`; Edit Contact opens with "Opt-In Status" off), the account menu's name form (`pg_contact_quick_save()`) and E-mail Preferences (`email_preferences.php`) for a member without a contact.
- E-mail Preferences writes the answer of a drawn box after that, to every contact of the address, so a tick stands.
- Those three do not call `pg_email_keep_opt_out()` after the INSERT: it would take the new contact's own 0 for a refusal and opt out a subscriber who has another contact with the address. For the same reason E-mail Preferences passes `$own_counts` false when the member moves to another address in the save that made the contact and no box was drawn.
- A writer that starts at 1 calls `pg_email_keep_opt_out()` right after the INSERT, before `pg_announce_contact_created()`: with one contact of the address opted out, all are.

## Which other places add a contact?
- Kept: the affiliate sign-up form, a contact made in the Workspace and `POST /customers` ([[email-address-moved]]), My Account profile (`pg_my_account_profile_new_contact_opt_in()`), a custom form that does not ask (`pg_cf_new_contact_keep_opt_out()`), Import Contacts and Import Users.
- Starts at 0 when nobody asked as well: registration and membership forms, social sign-in, checkout ([[opt-in-not-asked]]), a marketplace order's buyer (`includes/api/outbound/orders.php`).
- Answered by the person or staff: the box of a registration, a checkout or a custom form; the switch on Create Contact.
- Cannot meet one: an address typed into Create Campaign and the shop import (`includes/import/write_contact.php`) add a contact only when no contact has the address.
- Chat and bookings add no contact.

## What was left?
- `submit_order.php` still makes the contact of a signed-in buyer who leaves "update my contact" off with the default 1 and no e-mail address; billing information and express order write 0.
- Edit Contact gives its "Opt-In Status" to every contact of the address on each save (`pg_contact_form_sync_opt_in()`), also when the switch was not moved: a contact that starts at 0 beside a subscribed one switches that one off there.

Test: `tests/new_contact_opt_out_test.php`, `tests/opt_in_not_asked_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/opt-in-not-asked.md, docs/memory/core/newsletter-hunt.md
