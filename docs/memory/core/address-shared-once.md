---
name: address-shared-once
description: An address or phone number once shared stays shared for later personal data requests - the marks an erasure or a contact that leaves writes in the audit trail, how long they last
module: privacy_people, privacy_left_behind, contacts
---

## What is the rule?
- An address an erasure has once found shared stays shared for the requests after it (architect, 2026-12-24).
- "Who is meant?" is asked again, however many names are on the address. The tick "Also the records that carry only the address" is never set by itself; the line beside it names the day of the newest such erasure and how many records it left out.
- An address no erasure left records out for, with one name on it, asks nothing.
- A caller that cannot ask gets only the contact or account it started from.

## What happens when one of its people leaves?
- When a contact stops carrying an address or a number that another contact or account still carries, and records exist that carry only it, it is marked and the next request asks as after an erasure (architect, 2026-12-25). Held by nobody else: nothing is written.
- Every write that deletes, merges or changes a contact calls `pg_contact_left_behind($before)` after it, with the rows of `pg_audit_fetch_many()` (a visitor's write through `pg_audit_site_record()`); `tests/privacy_left_behind_test.php` finds a door that does not. Many contacts one by one: between `pg_contact_left_behind_batch(true)` and `(false)`, asked once.
- A merge passes the kept contact: what that one carries, nobody stopped carrying. A contact's own account is no other holder.
- A failed mark never stops the write; the error log and the Site Log say it.

## Where is it answered?
- In `pg_privacy_export_find()` alone (`people`, `choose`, `meant`), so the export, the erasure, a request's Answer tab, "Send a new link" and the retention rules agree. `pg_privacy_address_kept()` reads it; the day and count travel in `people['kept']`.
- Such an address is never among those only the person has (`meant['own']`), also when they were opened by id.

## Where is it remembered?
- On the erasure's audit line (`pg_privacy_erase_audit_entry()`): `left`, how many, and `marks`, the person tokens (`pg_privacy_person_token()`) of each address records were left out for. Never an address or a name. `person` stays the first address's token.
- A contact that leaves writes a line of its own: action `leave` on `person`, id 0, with `marks` alone (`pg_privacy_left_behind_mark()`). A number's mark is `pg_privacy_number_token()`.
- Neither key is written when nothing was left out. The export's line has none. No table or column of its own.
- `pg_privacy_address_marks()` makes the marks of what was left out (`pg_privacy_address_left_by()`). A contact without a name counts as a record left out.
- A later request that takes the records does not remove the mark.

## How long does it last?
- As long as the audit line (`leave` lines are kept like `erase`): three years, or longer when "Keep lines for" of the audit trail is set longer (0: for good). After that the address is ordinary again.
- When the site's `ENCRYPTION_KEY` changes, older marks no longer match.
- A site without a key makes no marks.

## What does it cost?
- One query a request, by the index on type, id and time: only lines about people are read, whatever else the trail holds.
- A removal, at 200,000 contacts and 100,000 text messages: 95 ms for one contact, 0.5 s for 200, 5 s for 5,000 in one batch. An address goes by the index `email_address`; a number has none and scans `contacts`, so its records are read first (`shared-phone-number-tick.md`).

## Where is it said?
- The erasure screen, under the Erase button, and the note of the `audit_log` line of the Personal data inventory (`note`, optional, said after the purpose; also in its Excel and PDF).

Tests: `tests/privacy_address_kept_test.php`, `tests/privacy_left_behind_test.php`.

Related: docs/memory/core/shared-marked-at-once.md, docs/memory/core/shared-phone-number-tick.md, docs/memory/core/personal-data-request-one-person.md, docs/memory/core/personal-data-erasure.md
