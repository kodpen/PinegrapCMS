---
name: contact-merge-member-id
description: The question of Merge Selected and of Merge (All Duplicate Contacts) says which member number stays and which go (#24118); read from the function that decides, its limits and cost
module: contact_merge_member_id
---

## What does the question say?
- Merge Selected: a line for each contact that stays where two different member numbers meet: the number that stays with the end of its membership, and the ones that go; ten lines, then how many more (`pg_contact_merge_member_ids_text()`).
- Merge (every contact of the view): one line with how many member numbers go (`pg_contact_merge_member_ids_count_text()`).
- Nothing when only one contact of a group has a number, or all have the same (letter case and outer blanks aside).

## Can the question differ from the merge?
- No: both read `pg_contact_merge_membership()` (the rule: `contact-merge-columns.md`) over the groups of `pg_contact_merge_plan()`, so a group that is not merged is not named. A change of the rule changes both.

## What does it cost?
- The groups with two numbers are found without the database; of them 200 at most are planned, and a count past that carries a "+".
- The Merge button's line is made as the view is drawn, and only when two contacts of one address have different numbers (`pg_contact_merge_member_ids_met()`). 51,000 contacts with 900 such pairs: the view took 450 ms instead of 350 (sandbox, 2027-01-01).

Related: docs/memory/core/contact-merge-columns.md, docs/memory/core/contact-merge-hunt.md, docs/memory/commerce/order-member-on-file.md
