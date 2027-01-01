---
name: contact-merge-member-id
description: Which member number stays when contacts are merged (that of the contact made first, the decision and its limit), and how the question of Merge Selected and Merge names it
module: contact_merge_member_id
---

## Which member number stays?
- Owner (2027-01-01): the number of the contact made first (the smaller contact number), whichever contact is kept; the end date comes from the membership that runs longest. Reason: the number on the member's card does not change.
- Its limit, accepted with it: when the member first got a number on the site and the office wrote its own later, the site's number stays. The question of the merge names both, and the office corrects it by hand.
- Not chosen: the office picks the number in the question; the number of the membership that runs longest, as before.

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
