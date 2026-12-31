---
name: contact-merge-earlier-holder
description: Merging contacts: which records of the merged number stay where they are (those older than the day its holder got it), how many the question names, the tables without a day, the trail after it
module: contact_merge_move
---

## Which records does a merge move?
- Architect (2026-12-31): the records of the merged number made since the number is its holder's (`contact-number-since.md`). Older ones are not moved. They keep the number and are tied to nobody, and stay so: a contact number is not given out again (`contact-number.md`).
- A number never given again: every record moves, as before.
- Every way to merge follows it: Merge and Merge Selected on All Duplicate Contacts both end in `merge_contacts()`.

## Where does the figure in the question come from?
- `pg_contact_merge_plan()` (`includes/fn/contacts.php`) decides which contacts become which; the question and the merge both ask it. `pg_contact_merge_left()` (`includes/fn/contact_merge_move.php`) reads the ids of the rows that stay; the question counts them, `pg_contact_holders_move()` leaves the same ids out.
- A record named by two columns is counted once. Merge reads it on page load only when a number of the site was given again; Merge Selected when it is asked.
- 4,000 duplicate contacts, 200 of their numbers given again: the page took 0.50-0.60 s with the question's figure, 0.40-0.43 s without. (confirmed 1, 2026-12-31)

## What is the day of a record?
- `pg_contact_holder_day()`: the table's column in `privacy_old_numbers.php`, else `day` of its entry in `pg_contact_holders()`. It is compared by `pg_contact_since_older()` (`contact_number_since.php`) alone, the one the readers use.
- No day of its own: a campaign recipient (`email_recipients`) stays when the number was given again; a workspace table link takes its row's `created_at`, an assist item its `started_at`, a workflow box result the start of its run.
- An order without a day stays, except a fee order, dated by its form or booking.
- What a nightly job recalculates (`customer_rhythm`, scores) is not counted.

## Which ERP account moves?
- Architect (2026-12-31): one newer than the day of its number, or one the merged contact's own card names (`contacts.erp_account_id`); the card of the contact that stays is turned to it (of several, to the one the merged card named). An older one no card names stays and is counted.
- `pg_contact_accounts()` (`includes/fn/contact_account.php`) decides it, for the merge as for every reader: `docs/memory/erp/erp-account-contact-holder.md`.
- One that will move still refuses a merge of two accounts; one of an earlier holder does not, under the merged number or the kept one.
- An account nobody can tell the owner of refuses the merge, under either number; the refusal names the account, and its form asks whose it is.
- The rule rests on who writes `contacts.erp_account_id`: a closed list in the test. Nothing may copy the link from `erp_accounts.contact_id` onto the card; the merge writes the card only for the account that moves.

## What about the trail after a merge?
- The merged number gets a `delete` line at the merge, so whoever had it later would start at the merge: nothing left behind becomes theirs.
- `pg_contact_merged_into($id, $at)` with a record's day follows a merge only for the holder of that day; a record of an earlier holder is not followed to the contact that stays.

## Which answers go on all the same?
- A marketing refusal under the number is still carried to the contact that stays; a permission of an earlier holder is not.

Test: `tests/contact_merge_earlier_holder_test.php`.

Related: docs/memory/erp/erp-account-contact-holder.md, docs/memory/core/contact-number-since.md, docs/memory/core/contact-holders.md, docs/memory/core/deleted-contact-old-number.md, docs/memory/core/contact-merge-different-names.md
