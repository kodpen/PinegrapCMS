---
name: address-names-counted
description: "Who is meant?" also counts the name on a record of the address without a contact or an account (a guest order, a form); what is left out and counted, what a retention rule does with it
module: privacy_people
---

## Whose name counts at an address?
- Architect (2026-12-31): the name on a record without a contact and an account counts as a person when the names on the address are counted. Another name there asks "Who is meant?" (`personal-data-request-one-person.md`; #23900).
- Names are compared by `pg_privacy_name_fold()`: letter case and spaces make no other name, an initial does.
- A contact that is gone, or an earlier holder of its number, is no contact here.
- An address without a contact asks too when its records carry two names.
- A name that stands only on a site chat, a mail conversation or an ERP account does not ask by itself (`by_address`, `tied-record-goes-by-owner.md`); once the address is shared it is listed.

## What happens to the name that is not ticked?
- Its records are left out and counted with those that carry only the address: `pg_privacy_address_left()`, the line "{n} records of this address are left out" on the export, the erasure and the Answer tab.
- The erasure marks the address, so it is shared from then on (`address-shared-once.md`).
- A record that names nobody goes by its own tick, as the address is no longer one person's.

## What of a caller that cannot ask?
- A retention rule, a job and the API never take such a record; they take what is tied to the contact they started from.
- The passive contacts rule counts it: `left` of its audit line (`pg_privacy_rule_counts_add()`), written only when there is one.
- A rule for orders or forms still takes the record it was started for, once its own time has come. What holds that record back (an open order, an open return) is asked of the record itself too.

## Where in the code?
- `pg_privacy_address_names()` gives each name with the addresses it stands at; `pg_privacy_export_find()` counts them, `pg_privacy_people_narrow()` lists them.

Tests: `tests/privacy_tied_records_test.php`.

Related: docs/memory/core/number-names-counted.md, docs/memory/core/address-shared-once.md, docs/memory/core/tied-record-goes-by-owner.md, docs/memory/core/privacy-retention-rules.md
