---
name: edit-contact-opt-in-moved
description: Edit Contact passes "Opt-In Status" to the other contacts of the address only when its switch was moved; how moved is measured, a changed address, a post without the drawn value
module: email_address_moved
---

## What does a save of Edit Contact write when "Opt-In Status" was not moved?
- No status: neither this contact's own (`opt_in` is left out of the UPDATE) nor the other contacts' of the address. Nobody answered, so nothing is written, as in [[opt-in-not-asked]].
- The address changed in the same save: `pg_email_keep_opt_out()` still runs, so an opt-out on either side opts out every contact of the new address ([[email-address-moved]]).

## What when it was moved?
- Every contact of the address takes it, on or off (`pg_contact_form_sync_opt_in()`): the staff member's own act. The audit line names them; the consent log gets no row for staff.

## How is "moved" measured?
- `pg_contact_form_opt_in_moved()` (pure, `includes/forms/contact_form.php`): the posted switch against `opt_in_was`, the value the form was drawn with; not against the row at the save, which may have changed while the tab was open (`ui/two-people-one-record-hunt.md`). It is read before `pg_contact_form_keep_unmoved()`.
- A post without `opt_in_was` moved nothing.

## Why?
- Before, each save gave the contact's status to every contact of the address: a phone number corrected on a subscribed contact subscribed another one that had said no, and one corrected on an opted-out contact opted out a subscriber.

## What about the other doors?
- The Contacts list's quick edit passes the status on only when the opt-in cell itself is changed.
- Opt-In Selected / Opt-Out Selected give it to the whole address: there it is always the answer. Create Contact does so only for "Has agreed" and "Has refused" (`create-contact-opt-in.md`).

Test: `tests/two_people_one_record_test.php`, `tests/email_address_moved_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/new-contact-keeps-opt-out.md, docs/memory/ui/two-people-one-record-hunt.md
