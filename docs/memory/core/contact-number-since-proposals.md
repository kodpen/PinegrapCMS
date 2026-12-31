---
name: contact-number-since-proposals
description: With which day a proposed change asks whether a contact number is still the same person's: a stored value with its record's day, a proposed value with the proposal's day; what Apply does then
---

## With which day does a proposed change ask?
- A stored value (the old value, what a deletion takes away): the day its record was made.
- A proposed value: the day of the proposal; once applied or undone, the day of that press.
- Where the number was given again after that day, nobody is named: the reader sees the number, or the kind's word.
- `pg_contact_since_holds()` answers both. The callers go through `includes/workspace/change_names.php`: `ws_change_contact_of_day($record, $id)` and `ws_change_contacts_meant($change, $ids)`.

## What does Apply do with an old proposal?
- One that would write such a number is refused, as one whose record has moved on.
- One on the contact itself is answered with "The record is gone."

## What does a new kind of change do?
- A field that names a contact stands in `ws_change_contact_fields()`; `tests/contact_since_change_card_test.php` turns red for one that does not. An ERP account's contact is not in it.
- A chain is headed by a contact only while the number is that person's for the proposal and for each step's record.

## What can it not tell?
- An older record tied by hand to today's holder of a number that was given again: no day of the tie is kept, so nobody is named.

Related: docs/memory/core/contact-number-since.md, docs/memory/core/contact-number-since-lists.md
