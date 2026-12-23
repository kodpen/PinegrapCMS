---
name: new-contact-keeps-opt-out
description: Every place that adds a contact and the opt-in it starts with: 0 and the mark contacts.opt_in_unasked where nobody was asked (no refusal of the address), else the opt-out of the address kept
module: email_address_moved, contact_unasked
---

## Why is this looked at?
- The column `contacts.opt_in` defaults to 1. A campaign goes to an address while one of its contacts is opted in, so a contact added with the column's default for an address that had unsubscribed was mailed again.

## What does a new contact do where nobody was asked?
- It starts at 0 with `contacts.opt_in_unasked` = 1, both written by the INSERT from one function, `pg_contact_opt_in_columns()` (as SQL: `pg_contact_opt_in_sql()`, `includes/fn/contact_unasked.php`); the other contacts of the address are not written.
- The contact is not mailed itself, and never takes another contact of its address off the list.
- Before, that 0 read as a refusal: the next save that called `pg_email_keep_opt_out()` for the address unsubscribed a subscriber who had another contact with it.
- Places: Create Contact on Edit User, the account menu's name form (`pg_contact_quick_save()`), E-mail Preferences without a drawn box, registration and membership forms, a provider sign-up and a checkout that did not ask ([[opt-in-not-asked]]), a marketplace order's buyer (`includes/api/outbound/orders.php`), a contact import without an Opt In column and with its switch off.
- My Account profile gives the answer the address has, a refusal first; where it has none the contact is marked (`pg_my_account_profile_new_contact_opt_in()`).

## Who clears the mark?
- Every write of `opt_in` that carries an answer, whoever gave it: the person, staff, the API, an import with the column. An answer for an address clears it on all its contacts (`pg_contact_answered_sql()` in the UPDATE; `pg_contact_answered()` where the writer passes by the contacts already at 0).
- Not İYS: a refusal pulled from it writes only opted-in contacts, which carry no mark; `iys_email_status` keeps the address off by itself.
- An Undo in the Workspace keeps the mark of a 0 it leaves and clears it where it switches the opt-in.
- Rows from before the column count as they did: a 0 is a refusal.

## Who reads it?
- `pg_email_keep_opt_out()` and whatever else asks whether an address refused: a refusal is `opt_in` 0 with the mark 0 (`pg_contact_refused_sql()`): a custom form's new contact, both imports, MailChimp's opt-out step, the Workspace's Undo.
- A merge: a refusal of any of the contacts holds, else a yes of any, and only marked ones leave a marked one (`pg_contact_merged_opt_in()`).
- Who is mailed reads `opt_in` = 1 alone, as before.
- Before the upgrade has added the column every 0 is a refusal (`pg_contact_unasked_ready()`).
- A writer that starts at 1 calls `pg_email_keep_opt_out()` right after the INSERT, before `pg_announce_contact_created()`: with one contact of the address refused, all are off.

## Which other places add a contact?
- Kept: the affiliate sign-up form, a contact made in the Workspace and `POST /customers` ([[email-address-moved]]), a custom form that does not ask (`pg_cf_new_contact_keep_opt_out()`), Import Contacts and Import Users.
- Answered by the person or staff: the box of a registration, a checkout or a custom form; the switch on Create Contact.
- Cannot meet one: an address typed into Create Campaign and the shop import (`includes/import/write_contact.php`) add a contact only when no contact has the address.
- Chat and bookings add no contact.

## Does Edit Contact pass a new contact's 0 on?
- No: a save that did not move "Opt-In Status" writes no status (`edit-contact-opt-in-moved.md`). For a marked contact the screen says "This person has not been asked yet." under the switch.

Test: `tests/contact_unasked_test.php` (fails when a write of `opt_in` leaves the mark out), `tests/new_contact_opt_out_test.php`, `tests/opt_in_not_asked_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/opt-in-not-asked.md, docs/memory/core/newsletter-hunt.md
