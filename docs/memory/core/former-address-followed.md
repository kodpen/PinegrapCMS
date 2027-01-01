---
name: former-address-followed
description: A personal data request follows the addresses and numbers the person had before a change, read from the audit trail - what is taken there, what is counted, what waits for a tick
module: privacy_former
---

## Which records under an address the person had before does a request find?
- Architect (2027-01-01): a request follows the former e-mail addresses and phone numbers of the person's contact and of its account. Before, a guest's booking, an e-mail or a chat under the old address was missed once the address had been changed without a merge (#24057).
- They are read from the trail's lines of each change, while those last ("Keep lines for"). A line before a delete line of the number is an earlier holder's. Merged and deleted contacts of the same name are followed too.
- Export, erasure, a request's Answer tab, the retention rules and what waits in a queue agree.

## What is taken there?
- A record with the person's own tie or name. A message goes by the name on the record it is about, a WhatsApp profile name counts when it is theirs.
- One with another name, or tied to somebody else who still exists, is left and counted: "{n} records of an address or phone number the person had before are left out".
- One that names nobody waits for a tick of its own, "Also the records that carry only what the person had before" (`former_only`), never set by itself. Beside it stands until which day each address or number was theirs. An address staff corrected may have been a stranger's.
- An ERP account goes by `privacy-person-accounts.md`.
- An erasure that leaves such records marks the address or number (`address-shared-once.md`); `left` of its audit line counts them.
- The former address is emptied in the trail with the other lines of the contact and the account, so a second request does not find it.

- The notice after an erasure says that records were left out, on the erase screen and after "Erase and send" (`pg_privacy_request_sent_text()`, #24166). Not after one that broke off and was finished: the trail's line is empty by then. The Answer tab said it before the first press.

## What if somebody else has the address today?
- With another name on a contact or an account: "Who is meant?" is asked, by names alone, and its tick for what carries only the address counts there. The address of today stays the person's alone.
- With the same name: not asked; what is tied to that other contact is left and counted.
- A former phone number somebody else has goes by the former tick.

## What of a caller that cannot ask?
- It takes what matches the name and counts the rest. The passive contacts rule also counts a named record at a former address as activity (`former_<table>_ids` in `pg_privacy_rule_activity_checks()`).

## Where in the code?
- `pg_privacy_old_changes()` is the one reader of these lines, beside `pg_privacy_old_lines()`. `pg_privacy_export_find()` answers `former`: `rows` (ids by table), `left`, `named`, `tied`, `values` (with the day).
- A former address never goes into `person['emails']`, unless somebody else has it. What is taken travels as row ids: `former` in what `pg_privacy_whose()` gives, `former_<table>_ids` in the erasure's scope. A lookup through `pg_privacy_address_where()` or `pg_privacy_erase_where()` needs nothing else.
- Not counted beside the tick: an earlier revision of a submission that held the address. It goes with the tick.

## How fast is it?
- 200,000 contacts, 300,000 audit lines, 100,000 orders, e-mails and texts each (MariaDB 10.11), median before and after: finding a person whose address never changed 195 and 198 ms, one with a former address and number 199 and 244 ms; the passive contacts rule 394 and 402 ms, 401 and 455 ms a contact. (confirmed 1, 2027-01-01)

Tests: `tests/privacy_former_test.php`.

Related: docs/memory/core/address-shared-once.md, docs/memory/core/merged-contact-followed.md, docs/memory/core/deleted-contact-old-number.md, docs/memory/core/shared-phone-number-tick.md
