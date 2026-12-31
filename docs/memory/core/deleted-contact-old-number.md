---
name: deleted-contact-old-number
description: A personal data export or erasure also takes the records tied to the number of a contact that carried the address and was deleted before; what is left out, how long the link lasts, its speed
module: privacy_old_numbers
---

## Which records of a deleted contact does an erasure find?
- Architect (2026-12-30): those tied to its old number too. The number is read only from the contact's `delete` lines in the audit trail, found by the address in the line's label; no column keeps it.
- `pg_privacy_export_find()` answers them in `old` (row ids by table, `numbers`, `left`), so export, erasure, a request's Answer tab and the retention rules see the same person.
- Old numbers never go into `person['contact_ids']`: they travel as row ids (`old_<table>_ids` in the scope). A new reader by contact uses `pg_privacy_scope_contact_rows()`.

## What if the number was given out again?
- Old MySQL and MariaDB versions can give the highest number again after a restart, so a row is taken only when its day is after the delete line of the number's holder before and not after the person's own.
- A row without a day is taken only when nobody else ever had the number; otherwise it is left out.
- Left-out rows are counted (`left`) and told as a warning on the erasure, the export and the Answer tab. The notice then does not say that the person has been erased; the status stays `ok`. The erasure's audit line holds the count alone as `old_number_left`; `left` there is a shared address's.
- Texts and cells that name a contact by number use only numbers nobody else had (`old_contact_ids`); what they leave is not counted.

## What of the person who holds the number today?
- Architect (2026-12-30): a record belongs to whoever held the number on the day it was made. A search for today's holder takes no record made before a `delete` line of the same number: export, erasure, a request's Answer tab and the retention rules alike.
- Such a number is `held` (`held_contact_ids` in the scope). It stays in `person['contact_ids']` for the contact's own row, groups and opt-ins; a reader of other tables takes `pg_privacy_scope_plain_contacts()` and the row ids.
- Left out and counted: a row without a day, and one from before a later merge into the number. One with the person's own address is found by it.
- A request is tied to the holder of the day it came in (`pg_privacy_request_contact()`), a retention rule's order or form to that of its own day.
- A number never given again, or held twice by the same person, is searched by itself, without a warning.

## What about a shared address?
- The deleted contact's name counts when the names on the address are counted: another name asks "Who is meant?"; a merged contact is no second person.
- The old number's records stand with those that carry only the address, never ticked by itself.
- A retention rule or a job cannot ask: on a shared address it takes nothing from the old number. With one name on the address it takes them.

## How long does the link last?
- As long as the delete line: `config.audit_log_retention_years`, 2 years by default, 1 to 10, or 0 for no limit. Without the line nothing leads to the records.
- An erasure clears the label of the line, so what it left out is not found by the address again.

## How fast is it?
- The label has no index; the search reads the contact `delete` lines. Whole search (MariaDB 10.11): 28 ms with 50,000 lines and 86 ms with 200,000 that hold no fields; 350 ms with 100,000 that hold 1.5 KB each. (confirmed 1, 2026-12-30)
- Today's holder, 200,000 contacts and 620,000 lines: 238 ms before the check of the number, 245 ms with it; 340 ms for a number given again. (confirmed 1, 2026-12-30)

## What does the API's customer delete leave?
- Forms, the order's copy, site chats and the audit line. An erasure request is finished in the panel, under Personal data erasure.

Pinned by `tests/privacy_old_numbers_test.php`.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/audit-trail-contacts.md, docs/memory/core/personal-data-request-one-person.md
