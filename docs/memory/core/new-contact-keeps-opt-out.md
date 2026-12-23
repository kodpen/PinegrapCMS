---
name: new-contact-keeps-opt-out
description: Every place that adds a contact and the opt-in it starts with: 0 and the mark contacts.opt_in_unasked where nobody was asked (no refusal of the address), else the opt-out of the address kept
module: email_address_moved
---

## Why is this looked at?
- The column `contacts.opt_in` defaults to 1. A campaign goes to an address while one of its contacts is opted in, so a contact added with the column's default for an address that had unsubscribed was mailed again.

## What does a new contact do where nobody was asked?
- It starts at 0 with `contacts.opt_in_unasked` = 1, both written by the INSERT from one function, `pg_contact_new_opt_in()` (`includes/fn/contact_unasked.php`); the other contacts of the address are not written.
- The mark says "this 0 is the code's, not the person's": the contact is not mailed itself, and it never takes another contact of its address off the list.
- Before, that 0 read as a refusal: the next save that called `pg_email_keep_opt_out()` for the address unsubscribed a subscriber who had another contact with it.
- Places: Create Contact on Edit User, the account menu's name form (`pg_contact_quick_save()`), E-mail Preferences without a drawn box, registration and membership forms, a provider sign-up and a checkout that did not ask ([[opt-in-not-asked]]), a marketplace order's buyer (`includes/api/outbound/orders.php`).

## Who clears the mark?
- Every write of `opt_in` that carries an answer, whoever gave it: the person, staff, the API when the field is sent, an import with the column. An answer written to every contact of an address clears it on all of them.
- Rows from before the column hold 0 and count as a refusal, as they did.

## Who reads it?
- `pg_email_keep_opt_out()` and whatever else asks whether an address refused: a refusal is `opt_in` 0 with the mark 0 (`pg_contact_refused_sql()`).
- A writer that starts at 1 calls `pg_email_keep_opt_out()` right after the INSERT, before `pg_announce_contact_created()`: with one contact of the address refused, all are off.

## Which other places add a contact?
- Kept: the affiliate sign-up form, a contact made in the Workspace and `POST /customers` ([[email-address-moved]]), My Account profile (`pg_my_account_profile_new_contact_opt_in()`), a custom form that does not ask (`pg_cf_new_contact_keep_opt_out()`), Import Contacts and Import Users.
- Answered by the person or staff: the box of a registration, a checkout or a custom form; the switch on Create Contact.
- Cannot meet one: an address typed into Create Campaign and the shop import (`includes/import/write_contact.php`) add a contact only when no contact has the address.
- Chat and bookings add no contact.

## Does Edit Contact pass a new contact's 0 on?
- No: a save that did not move "Opt-In Status" writes no status (`edit-contact-opt-in-moved.md`). For a marked contact the screen says "This person has not been asked yet." under the switch.

Test: `tests/contact_unasked_test.php`, `tests/new_contact_opt_out_test.php`, `tests/opt_in_not_asked_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/opt-in-not-asked.md, docs/memory/core/newsletter-hunt.md
