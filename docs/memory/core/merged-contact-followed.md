---
name: merged-contact-followed
description: A personal data request with the address of a contact that was merged away follows the merge to the contact that was kept; what is taken with the same name and with another, how long it lasts, speed
module: privacy_merged
---

## Which records does a request with a merged contact's address find?
- Architect (2026-12-31): those of the contact that was kept too, along a chain of merges to its end (ten at most).
- One name on all of them: the kept contact, its account and its records are the person's.
- Different names, the one between two merges included: "Who is meant?" is asked, and each record goes by the name it carries. One without a name waits for the tick "Also the records that carry only the address".
- The request of the kept contact follows the same rule: a record in the other's name is neither found nor erased.
- The kept contact was deleted since: its records are found by its old number and day (`deleted-contact-old-number.md`), with another name again by name.
- The addresses the merged contacts of the same name had are the person's too, asked from the kept contact as well: a booking, a message or an order that carries only the old address is found. When somebody else has one of the addresses, "Who is meant?" is asked and what names nobody there waits for the tick (`merged_emails`, `pg_privacy_merged_emails()`).
- Names are compared by `pg_privacy_people_shared()`. A merged contact that had the kept one's own address is no second person.
- Export, erasure, a request's Answer tab, the passive contacts rule and what waits in a queue follow `pg_privacy_export_find()`, so they agree.

## What decides where the name does not?
- The account behind the record; an account that came with a merged contact goes with its own address.
- A WhatsApp profile name that is one of the names; an address only one of them has. A name none of them has counts as no name.
- An ERP account stays with the kept contact, never by the tick; scores and the buying rhythm too.

## What of a caller that cannot ask?
- It takes nothing from beyond a merge with another name. The passive contacts rule takes what carries the contact's own name or own address and counts the rest in `left`.

## What is said?
- "Records were found through a merged contact." on Personal data export, Personal data erasure and the Answer tab (`pg_privacy_merged_text()`). What is left out is counted with the records of the address.

## How long does it last?
- As long as the merge's lines in the audit trail. Afterwards the kept contact has everything under it.
- An erasure of the one empties their line. The other's request still asks, without naming them.

## Where in the code?
- `pg_privacy_merged_add()` finds the merges, `pg_privacy_merged_rows()` sorts the records under the kept contact. They travel as row ids in `old`, the contact among `held`, so every reader that keeps to `old_<table>_ids` follows. A new table with a contact number needs its line in `pg_privacy_old_tables()` alone.

## How fast is it?
- 200,000 contacts, 300,000 audit lines, 100,000 orders (MariaDB 10.11), median before and after: a contact without a merge 85 and 87 ms, with one 85 and 86 ms; an address that leads to another name 89 and 87 ms.
- An address that leads to a contact of the same name 88 and 171 ms: the kept contact's address is looked for in the labels too, which have no index. The merge lines are read by the index on the record and on the request. (confirmed 1, 2026-12-31)

Tests: `tests/privacy_merged_test.php`.

Related: docs/memory/core/deleted-contact-old-number.md, docs/memory/core/contact-merged-into.md, docs/memory/core/personal-data-request-one-person.md, docs/memory/core/contact-merge-different-names.md
