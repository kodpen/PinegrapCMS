---
name: create-contact-opt-in
description: Create Contact's "Opt-In Status" is three choices, Not asked yet, Has agreed, Has refused: what each writes, an address that refused before, an old open page, the doors beside it [decision]
module: contact_unasked, marketing_refusal
---

## What are the three choices?
- Architect (2026-12-25): "Not asked yet" is chosen first, then "Has agreed" and "Has refused", so an untouched control is no answer. Before, a switch left off was stored as the person's refusal and opted out the address's other contacts.
- One radio field `opt_in` drawn as a segmented control (`pg_contact_form_new_opt_in_field()`): '' not asked, '1' agreed, '0' refused.
- `pg_contact_form_new_opt_in()` (pure) reads the post: anything but '1' and '0' is not asked. A page opened while it was a switch posts '1' when on and nothing when off, so it reads as agreed or not asked.

## What does a save write?
- Not asked yet: `opt_in` 0 with `opt_in_unasked` 1; no consent row, no event, the address's other contacts are not written.
- Has agreed / Has refused: the answer without the mark, given to the address's other contacts and kept in the consent log, source `panel`, after `customer.created` (`staff-answer-consent-rows.md`).
- Without an e-mail address the contact takes the same three; there is nobody else to reach and no row.

## What of an address that refused before?
- `pg_contact_form_address_refused()`, asked before the INSERT: a contact on file opted out (not only unasked), or the last answer in the consent log is a refusal, also one whose contact is gone and one a file gave.
- Then the contact is stored as refused whatever was chosen. After "Not asked yet" or "Has agreed" the list says "This e-mail address opted out earlier, so the contact stays opted out."; no contact is named.
- A refusal a contact on file holds reaches all of the address (`pg_email_keep_opt_out()`, before the event); it gets a consent row only where the log did not hold it yet. One the log alone holds writes no other contact and no row, as in the imports (`refusal-outlives-contact.md`).
- A person who agrees after all is switched on Edit Contact.

## Which other doors make a contact by hand?
- The Workspace's new contact sends only what was changed: "Opt-In" left at No is not sent, so the contact is unasked. It has no way to say refused.
- `/create contact`, Create Contact on Edit User and the account menu's name form ask nothing: unasked. On Edit User a refusal of the address stands (`pg_user_contact_make()`).
- An order or an ERP account screen makes no contact by hand; a checkout and a marketplace order start unasked (`new-contact-keeps-opt-out.md`).
- Every "Create Contact" link opens the screen; none posts to it.

## What was left?
- Contacts stored as refused by an untouched switch before this are not changed: what was meant cannot be told.
- Edit Contact keeps its switch; nobody is set back to not asked there (`edit-contact-opt-in-moved.md`).
- The labels are "Has agreed" / "Has refused": the shared keys "Agreed" and "Refused" are translated as a deal reached and a thing turned down.

Test: `tests/create_contact_opt_in_test.php` (SQLite), `tests/contact_form_test.php`.

Related: docs/memory/core/new-contact-keeps-opt-out.md, docs/memory/core/refusal-outlives-contact.md, docs/memory/ui/contact-form-refused-save.md
