---
name: personal-data-request-one-person
description: The rule that a personal data request answered for one person never hands out or erases another person's records, and the "Who is meant?" ticks that keep it
module: privacy_people
---

## Whose records does a personal data request take?
- A personal data request answered for one person never hands out or erases another person's records (architect, 2026-12-23).
- When the contacts of an address carry different names, "Who is meant?" lists the people and staff tick them; nobody ticked is refused. With one name there is no extra step.
- Records that carry only the address have a tick of their own; without it they are left out and the screen says how many. A form submission that carries only the person's address follows the same tick, in the export and in the erasure alike.
- What a pack holds is unchanged (owner, 2026-10-28).

## Where is it asked?
- Personal data export, Personal data erasure, and a request's Answer tab under Gather. The request is sent only with the ticks whose records were shown; "Send a new link" asks again.
- The ticks are checked on the server against the list (`pg_privacy_people_choice()`), never trusted from the form.

## How does the code keep to it?
- `includes/fn/privacy_people.php`. `pg_privacy_export_find()` answers `people`, `choose` and `meant`; the pack and the erasure stop at status `choose`.
- Every lookup by an address, a number or a key of them goes through `pg_privacy_address_where()` with the table's name: a record's own contact or account decides, then the name it carries.
- A new table found by an address gets its line in `pg_privacy_address_owners()`, saying which columns name the person; without one its rows count as carrying only the address. A new erase entry needs nothing else.
- A caller that cannot ask gets only the contact or account it started from.
- A new request is tied to the contact with the name given (`pg_privacy_request_person()`).

Test: `tests/privacy_people_test.php`.

Related: docs/memory/core/personal-data-export.md, docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-request-answer.md
