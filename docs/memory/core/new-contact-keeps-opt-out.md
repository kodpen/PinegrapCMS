---
name: new-contact-keeps-opt-out
description: Every place that adds a contact and its opt-in when the address unsubscribed before: Create Contact on Edit User, the account menu name form, E-mail Preferences, forms, checkout, imports
module: email_address_moved
---

## Why is this looked at?
- `contacts.opt_in` starts at 1. A campaign goes to an address while one of its contacts is opted in, so a contact added with the column's default for an address that had unsubscribed was mailed again.

## What does a new contact do?
- Its writer calls `pg_email_keep_opt_out()` right after the INSERT, before `pg_announce_contact_created()`: with one contact of the address opted out, all are. An address without an opt-out is not touched.
- Three places that asked nobody and lost it use it now: the Create Contact button on Edit User (`edit_user.php`), the account menu's name form (`pg_contact_quick_save()`), and E-mail Preferences (`email_preferences.php`) for a member without a contact, where a designed page draws no opt-in box.
- A box the person ticks on E-mail Preferences is written after it, so that yes stands.

## Which other places add a contact?
- Kept: the affiliate sign-up form, a contact made in the Workspace and `POST /customers` ([[email-address-moved]]), My Account profile (`pg_my_account_profile_new_contact_opt_in()`), a custom form that does not ask (`pg_cf_new_contact_keep_opt_out()`), Import Contacts and Import Users.
- Starts at 0 when nobody asked: registration and membership forms, social sign-in, checkout ([[opt-in-not-asked]]), a marketplace order's buyer (`includes/api/outbound/orders.php`).
- Answered by the person or staff: the box of a registration, a checkout or a custom form; the switch on Create Contact.
- Cannot meet one: an address typed into Create Campaign and the shop import (`includes/import/write_contact.php`) add a contact only when no contact has the address.
- Chat and bookings add no contact.

## What was left?
- A checkout by a signed-in buyer without a contact who leaves "update my contact" off makes a contact with no e-mail address and the default 1. No campaign reaches it; an address written into it later on Edit Contact keeps its opt-out.
- Edit User, the name form and E-mail Preferences still take the default 1 for an address no contact has; My Account profile writes 0 there.

Test: `tests/new_contact_opt_out_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/opt-in-not-asked.md, docs/memory/core/newsletter-hunt.md
