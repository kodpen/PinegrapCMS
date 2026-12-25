---
name: submitted-form-delete-contacts
description: Submitted Forms, Delete Selected: how many contacts the forms name, the switch "Delete them too" (off), which contacts and accounts go, what keeps one and the closing message (#19139)
module: submitted_form_contacts
---

## What does the question before Delete Selected say?
- "Contacts of these forms that stay: 34." and, for who may delete contacts, the switch "Delete them too", off. Switched on it says how many go, how many stay and why, a count for each reason. `delete_submitted_forms.php` words it on the press (`data-confirm-ask="rows_count"`). Before (#19139): junk forms went and their contacts, accounts and queued e-mails stayed without a word.
- Without contact rights (`validate_contacts_access()`): the number, no switch, and a posted `delete_contacts` does nothing. A role 3 user's contact outside their groups stays.
- Delete All Forms says the number too, without the switch; the single delete, the API and the assistant have neither.
- Delete Selected also counts the other records that name a chosen one (`designer/collection-dead-reference.md`).

## What keeps a contact?
- `pg_submitted_form_contacts_kept()` (`includes/fn/submitted_form_contacts.php`), first reason of `pg_submitted_form_contact_reasons()`: a used account, an ERP account, an order, a booking, a queue ticket, a membership, an affiliate code, a granted consent, another record, another submission, a group the form did not add, a note, a last write that is not the submission's own (`PG_SUBMITTED_FORM_CONTACT_SECONDS`), no right.
- "A last write not the submission's own" stands in for "made by this form", which no column says: it keeps an imported or merged contact, and one staff edited since.
- No list of its own: the holders are `pg_contact_holders()` less `pg_submitted_form_contact_traces()` (what a submission itself leaves), and the tables that `pg_privacy_erase_tables()` keeps and finds by e-mail address. A holder added later keeps its contacts until it is named a trace.

## Which accounts go?
- Only one never used: opened by a form, no password ever set (algo 3), no passkey or identity, no right, order, booking, subscription, comment or work (`pg_user_left_behind()`), for role 0 to 2. It goes through `pg_user_delete()`. Any other account keeps its contact (`core/contact-delete-refusals.md`).

## Do the count and the delete agree?
- The reasons are asked again after the forms went and before the contacts go: an order placed while the question was open keeps its contact. The closing message says what was deleted and what stayed, with the reasons.
- Each contact goes as from the Contacts list: for good, out of its groups, one audit line.

## How long do 500 take?
- Sandbox: the question under 1 s, the delete about 3 s. The mail queue is read once a request, not once a form.

Tests: `tests/submitted_form_contacts_test.php`. Related: docs/memory/data/submitted-form-delete-thread.md, docs/memory/core/contact-holders.md
