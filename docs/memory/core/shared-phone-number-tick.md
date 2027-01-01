---
name: shared-phone-number-tick
description: Records that carry only a phone number several people have, in a personal data export or erasure - their own tick, when it appears, what goes by it, what the lookup costs
module: privacy_numbers
---

## When is a number shared?
- A contact with another name has it, a record of it carries another name (`number-names-counted.md`) or is tied to somebody with another name (`tied-record-is-a-sign.md`), or it is marked (`address-shared-once.md`). Numbers are read as the text messages read them (`pg_sms_number()`, by the contact's own country), so 0171… and +49 171… are one.

## What is asked?
- A tick alone, "Also the records that carry only the phone number", with how many and why beside it. Never set by itself, and only when such records exist.
- Who else has the number is not listed: a switchboard or a family's landline stands on many contacts. "Who is meant?" with names stays for addresses.
- With a shared address too, both ticks stand; the address tick does not take a shared number's records.
- Without the tick the records stay out, also for a caller that cannot ask. An erasure that leaves them marks the number.
- A record with a contact, account or name of its own goes by that; one with another name is counted beside the tick and never taken. A number of one person alone: no tick, all taken but what is tied to somebody else (`tied-record-goes-by-owner.md`).
- On a request's Answer tab the tick is under Gather, and the answer's step says what is left out until it is ticked. An answer nobody changed is prepared again when the ticks change (`pg_privacy_request_draft()`).

## Where in the code?
- `pg_privacy_people_with_numbers()`, called by `pg_privacy_export_find()` alone: `number` (`shared`, `only`, `left`, `named`, `profiles`, `ticked`, `kept`).
- Every lookup by a number or its hash takes `pg_privacy_number_meant()` where one by an address takes `meant`: `pg_privacy_erase_where()` for the keys `phones` and `feedback_hashes`, the export's own reads.
- `pg_privacy_number_rows()` reads the places from `pg_privacy_erase_tables()`; a new table found by `phones` needs nothing else.

## What does it cost?
- No index serves a contact's phone: it is stored as typed. 200,000 contacts: 75 ms for one number (its last digits looked for first), 0.4 s for 200 in one query. The records are read first; contacts are scanned only for a number with a record that is not plainly the person's.
- The passive contacts rule keeps its 5 seconds a tick and goes on from its cursor. About 195,000 contacts, each sharing its number (worst case, one run each, the test suite ran beside it): 65 contacts a tick (78 ms each) where every number has a text message, 193 (26 ms) before; 96 (52 ms) without such records, 177 (28 ms) before; the marks at the end of a tick 0.6 to 0.8 s more.

Tests: `tests/privacy_left_behind_test.php`.

Related: docs/memory/core/number-names-counted.md, docs/memory/core/address-shared-once.md, docs/memory/core/personal-data-request-one-person.md, docs/memory/ui/phone-search-places.md
