---
name: personal-data-request-one-person
description: The rule that a personal data request answered for one person never hands out or erases another person's records, and the "Who is meant?" ticks that keep it
module: privacy_people, privacy_own_forms
---

## Whose records does a personal data request take?
- A personal data request answered for one person never hands out or erases another person's records (architect, 2026-12-23).
- When the contacts of an address, or its records without a contact (`address-names-counted.md`), carry different names, "Who is meant?" lists the people and staff tick them; nobody ticked is refused. With one name there is no extra step, unless an earlier erasure found the address shared (`address-shared-once.md`).
- So it is when a record of the address is tied to somebody with another name (`tied-record-is-a-sign.md`).
- Records that carry only the address have a tick of their own; without it they are left out and the screen says how many.
- Records that carry only a shared phone number have their own: `shared-phone-number-tick.md`.
- An address they had before: `former-address-followed.md`.
- With one name at the address, a record tied to another contact or account stays that one's: `tied-record-goes-by-owner.md`.
- What a pack holds is unchanged (owner, 2026-10-28).

## Which form submissions carry only the address?
- Architect (2026-12-24): a form submission that carries only the person's address follows the address-only tick, in the export and in the erasure alike.
- The form's own field for the sender's address holds it, by the rule of `get_submitter_email_address()` (`pg_privacy_form_sender()`): the field filed with the contact's address, else the form's only e-mail field. No contact and no account that still exists is behind the record.
- Ticked: whole, with uploads, signature and revisions. Not ticked: nothing of it is touched and it is counted. With one name at the address it is taken, as every record of the address.
- One the person's account sent or saved for somebody else without a contact saying so (saved for later, or its address had used up its day) goes by the first name answered (`pg_privacy_forms_for_another()`): the other person is listed under "Who is meant?" and it goes only with them. Before, the account's erasure deleted it.
- Any other e-mail field (a second parent, a referee) loses its value, and the export gives that field alone, with the form, the day and a `note` (`pg_privacy_export_named_in()`).
- An answer given for a place of somebody else's order is ticked place by place: `privacy-order-places.md`.
- One that answers a first or last name goes by the name. A record entered by staff for somebody counts; one under the person's own staff account is for staff to look at (`submission-sent-over-ipv6.md`). A row another record lists is that record's.
- Both read `form_ids` of `pg_privacy_erase_scope()` (`pg_privacy_address_only_forms()`).

## Where is it asked?
- Personal data export, Personal data erasure, and a request's Answer tab under Gather. The request is sent only with the ticks whose records were shown; "Send a new link" asks again.
- The ticks are checked on the server against the list (`pg_privacy_people_choice()`), never trusted from the form.

## How does the code keep to it?
- `includes/fn/privacy_people.php`. `pg_privacy_export_find()` answers `people`, `choose` and `meant`; the pack and the erasure stop at status `choose`.
- Every section of a person's data copy follows the persons chosen, and the erasure takes the same records.
- Every lookup by an address, a number or a key of them goes through `pg_privacy_address_where()` with the table's name: a record's own contact or account decides, then the name it carries; for a booking and a request the name comes first (`name_first`).
- A new table found by an address gets its line in `pg_privacy_address_owners()`, saying which columns name the person; without one its rows count as carrying only the address. A new erase entry needs nothing else.
- A caller that cannot ask gets only the contact or account it started from.
- A new request is tied to the contact with the name given (`pg_privacy_request_person()`).

Tests: `tests/privacy_people_test.php`, `tests/privacy_address_forms_test.php`, `tests/privacy_persons_chosen_test.php`.

Related: docs/memory/core/personal-data-export.md, docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-request-answer.md
