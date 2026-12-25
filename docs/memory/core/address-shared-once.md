---
name: address-shared-once
description: An address an erasure has once found shared stays shared for the personal data requests after it - the mark on the erasure's audit line, who reads it, how long it lasts
module: privacy_people
---

## What is the rule?
- An address an erasure has once found shared stays shared for the requests after it (architect, 2026-12-24).
- "Who is meant?" is asked again, however many names are on the address. The tick "Also the records that carry only the address" is never set by itself; the line beside it names the day of the newest such erasure and how many records it left out.
- An address no erasure left records out for, with one name on it, asks nothing.
- A caller that cannot ask gets only the contact or account it started from.

## What happens when one of its people leaves?
- When a contact stops carrying an address or a mobile number that another contact or account still carries, and records exist that carry only it, it stays shared for the next request, as after an erasure (architect, 2026-12-25).

## Where is it answered?
- In `pg_privacy_export_find()` alone (`people`, `choose`, `meant`), so the export, the erasure, a request's Answer tab, "Send a new link" and the retention rules agree. `pg_privacy_address_kept()` reads it; the day and count travel in `people['kept']`.
- Such an address is never among those only the person has (`meant['own']`), also when they were opened by id.

## Where is it remembered?
- On the erasure's audit line (`pg_privacy_erase_audit_entry()`): `left`, how many, and `marks`, the person tokens (`pg_privacy_person_token()`) of each address records were left out for. Never an address or a name. `person` stays the first address's token.
- Neither key is written when nothing was left out. The export's line has none. No table or column of its own.
- `pg_privacy_address_left_by()` collects what the records left out were found by, `pg_privacy_address_marks()` turns it into marks. A contact without a name counts as a record left out.
- A later request that takes the records does not remove the mark.

## How long does it last?
- As long as the audit line: three years, or longer when "Keep lines for" of the audit trail is set longer (0: for good). After that the address is ordinary again.
- When the site's `ENCRYPTION_KEY` changes, older marks no longer match. The same goes for a mark made while the address's domain had another spelling.
- A site without a key makes no marks.

## What does it cost?
- One query a request, by the index on type, id and time: only lines about people are read, whatever else the trail holds. Measured with 500,000 other lines: 50 ms with 20,000 lines about people (2–3 ms for 1,000).

## Where is it said?
- The erasure screen, under the Erase button, and the note of the `audit_log` line of the Personal data inventory (`note`, optional, said after the purpose; also in its Excel and PDF).

Tests: `tests/privacy_address_kept_test.php`.

Related: docs/memory/core/personal-data-request-one-person.md, docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-inventory.md
