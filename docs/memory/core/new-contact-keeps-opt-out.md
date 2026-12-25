---
name: new-contact-keeps-opt-out
description: Every place that adds a contact and the opt-in it starts with: 0 and the mark contacts.opt_in_unasked where nobody was asked (no refusal of the address), else the opt-out of the address kept
module: email_address_moved, contact_unasked
---

## What does a new contact do where nobody was asked?
- It starts at 0 with `contacts.opt_in_unasked` = 1, both in the INSERT, from `pg_contact_opt_in_columns()` (as SQL `pg_contact_opt_in_sql()`, `includes/fn/contact_unasked.php`), never at the column's default 1. The address's other contacts are not written.
- It is not mailed, and takes no other contact of its address off the list.
- Places: Create Contact with "Not asked yet" ([[create-contact-opt-in]]), Create Contact on Edit User, the account menu's name form (`pg_contact_quick_save()`), E-mail Preferences without a drawn box, registration and membership forms, a provider sign-up and a checkout that did not ask ([[opt-in-not-asked]]), a guest's booking with a deposit, a marketplace order's buyer, a contact or user import without an Opt In column and with its switch off, or whose cell says nothing.
- Since PR #19902: `POST /customers` without `opt_in` (`api/api-customers-hunt.md`; before: 1), a shop import whose file has no consent column or where it is left out (before: a plain 0; `platform/import-shopify.md`).
- Since PR #19764 (before: 1): an address typed into Create Campaign (also `POST /campaigns` and the Workspace; the campaign still goes to it, stored without a contact), a custom form that does not ask, the affiliate sign-up form, a Workspace contact whose change does not name the opt-in. Stored contacts were not changed.
- A custom form whose own group is a mailing list (e-mail subscription on) is a yes: 1 (`pg_cf_new_contact_opt_in_sql()`).
- My Account profile gives the answer the address has, a refusal first; where it has none the contact is marked (`pg_my_account_profile_new_contact_opt_in()`).

## Who clears the mark?
- Every write of `opt_in` that carries an answer: the person, staff, the API, an import with the column. An answer for an address clears it on all its contacts (`pg_contact_answered_sql()` in the UPDATE; `pg_contact_answered()` where the writer passes by the contacts already at 0).
- Not İYS: a refusal pulled from it writes only opted-in contacts, which carry no mark.
- An Undo in the Workspace keeps the mark of a 0 it leaves and clears it where it switches the opt-in.

## Who reads it?
- Whatever asks whether an address refused: `opt_in` 0 with the mark 0 (`pg_contact_refused_sql()`): `pg_email_keep_opt_out()`, a custom form's new contact, both imports, MailChimp's opt-out step, the Workspace's Undo.
- A merge: a refusal of any contact holds, else a yes of any, and only marked ones leave a marked one (`pg_contact_merged_opt_in()`).
- Who is mailed reads `opt_in` = 1 alone.
- Rows from before the column, and every row until the upgrade has added it (`pg_contact_unasked_ready()`): a 0 is a refusal.

## Does a refusal of the address reach the new contact?
- Yes: `pg_email_keep_opt_out()` right after the INSERT, before `pg_announce_contact_created()`. A contact started at 0 unasked passes `$own_counts` false, for a site not upgraded yet.
- Affiliate sign-up, Workspace, `POST /customers` ([[email-address-moved]]), a custom form (`pg_cf_new_contact_keep_opt_out()`), Import Contacts, Import Users.
- Create Campaign and the shop import (`includes/import/write_contact.php`) add a contact only when no contact has the address.

## Does Edit Contact pass a new contact's 0 on?
- No: a save that did not move "Opt-In Status" writes no status (`edit-contact-opt-in-moved.md`). For a marked contact the screen says "This person has not been asked yet." under the switch.

Test: `tests/contact_unasked_test.php` (fails when a write of `opt_in` leaves the mark out, or a new contact leaves `opt_in` to the column), `tests/new_contact_opt_out_test.php`, `tests/opt_in_not_asked_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/opt-in-not-asked.md, docs/memory/core/newsletter-hunt.md
