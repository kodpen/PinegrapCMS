---
name: contact-merge-member-id
description: Which member number stays when contacts are merged (that of the contact made first, the decision and its limit), and how the question of Merge Selected and Merge names it
module: contact_merge_member_id
---

## Which member number stays?
- Owner (2027-01-01): the number of the contact made first (the smaller contact number), whichever contact is kept; the end date comes from the membership that runs longest. Reason: the number on the member's card does not change.
- Its limit, accepted with it: when the member first got a number on the site and the office wrote its own later, the site's number stays. The question of the merge names both, and the office corrects it by hand.
- More rules: a contact without a number does not count; the same number in other letters is no change; the warning date goes with the end date. A number without an end date is a membership without an end, the longest.
- Not chosen: the office picks the number in the question; the number of the membership that runs longest, as before.

## What of a contact merged twice?
- The number is as old as the contact it came from: `pg_contact_merge_numbers_from()` reads it from the merge lines of the trail and the cards on the delete lines beside them, and the plan puts it on the row (`number_from`). M103 that came from contact 3 to contact 7 stays when 7 and 5 merge.
- Limit: past the trail's retention, or once the number was typed by hand, the contact's own number counts.

## What happens with the number that went?
- It is on no contact any more: linking an account by it is refused, and the membership entrance sends no e-mail and answers its one sentence for every request. Before (2026.4.10 too) this met the member who typed the number on the card.

## What does the question say?
- Merge Selected: a line for each contact that stays where two different member numbers meet: the number that stays, the end date it gets, and the ones that go; ten lines, then how many more (`pg_contact_merge_member_ids_text()`).
- Merge (every contact of the view): one line with how many member numbers go (`pg_contact_merge_member_ids_count_text()`).
- Nothing when only one contact of a group has a number, or all have the same (letter case and outer blanks aside).

## Can the question differ from the merge?
- No: both read `pg_contact_merge_membership()` over the groups of `pg_contact_merge_plan()`, so a group that is not merged is not named. A change of the rule changes both.

## What does it cost?
- The groups with two numbers are found without the database; of them 200 at most are planned, and a count past that carries a "+".
- The Merge button's line is made as the view is drawn, and only when two contacts of one address have different numbers (`pg_contact_merge_member_ids_met()`). 51,000 contacts with 900 such pairs: the view took 450 ms instead of 350 (sandbox, 2027-01-01). Of 900 pairs the line alone takes 38 ms, 208 ms when every contact had been merged into before.

Related: docs/memory/core/contact-merge-columns.md, docs/memory/core/contact-merge-hunt.md, docs/memory/commerce/order-member-on-file.md, docs/memory/commerce/order-cancel-merged-contact.md
