---
name: contact-merge-columns
description: merge_contacts(): the one SELECT list of both merge screens, which value wins (addresses, membership, affiliate, IYS), group opt-outs and SMS refusals, the write order and the lock
module: contacts
---

## Which columns does a merge read?
- `pg_contact_merge_select($optional)` (`includes/fn/contacts.php`, pure): one SELECT list for Merge Contacts (`view_contacts.php`) and Merge Selected (`edit_contacts.php`): every data column of the contact, the picture (`image`, `file_id`), `tax_number`, `tax_office`, `parasut_contact_id`, then `contact_user.user_id as user_id` and `contacts.timestamp`.
- Why one list? `merge_contacts()` fills a blank column of the contact that stays from the merged contact, so a column it did not read went with the deleted row. Before #5325 each screen listed its own columns and neither had the tax id or the IYS answers; Merge Selected had no picture either.
- `pg_contact_merge_optional_columns(pg_contact_merge_schema_columns())`: `iys_email_status` (11.0.39) and `iys_sms_status` (11.0.136) and `opt_in_unasked` only when the schema has them. The last goes with `opt_in` (`pg_contact_merged_opt_in()`: a refusal, else a yes, else nobody asked), never as a blank filled in. `erp_account_id` is never read: `pg_contact_holders_move()` sets it when the account moves.
- Test: `tests/contact_merge_columns_test.php`.

## What does the merge write into the contact that stays?
- `pg_contact_merge_columns($keep, $merged, $exclude)` (pure), for both branches: a column still at its default (`pg_contact_merge_filled_columns()`, `pg_contact_merge_value_blank()`: empty text, a zero number, `0000-00-00`) takes the first value of the merged contacts, newest first. The branch with an account also leaves out `user`, which it sets itself (#7600, #7735).
- Columns that describe one thing are taken together (#18458). `pg_contact_merge_ranked()`: the affiliate code with its name, approval and rate (approved over waiting), `image` with `file_id`. The kept contact wins a tie.
- `pg_contact_merge_membership()`: the end date with its warning date from the longest membership (an empty date beside a member id is a membership without an end), the member number from the contact made first (`contact-merge-member-id.md`).
- `pg_contact_merge_set()`: each address, and `tax_number` with `tax_office`: blanks are filled only from a contact that contradicts nothing; a country alone, or an office without a number, is replaced by a whole set.
- `pg_contact_merge_iys()`: a refusal wins over an approval; the SMS answer only from contacts with the mobile number that stays.

## What happens to the contact groups and opt-outs?
- `pg_contact_merge_group_plan()` (pure): every group of any of the contacts is joined; an `opt_in` row of 0 of any of them stays 0 for the kept contact, a member of the group or not. No row is subscribed, and none is written (#7599).
- SMS marketing answer in `consent_log` (`pg_contact_merge_sms_answer()`, `includes/fn/contact_merge_move.php`): the log's rows stay, one more is written for the contact that stays. A no under any merged number always, a yes only of its present holder; one given at a checkout keeps the source `checkout`, as only that source covers the order's billing phone.
- A merged yes is written only when nobody said no, the contact that stays never answered, and the yes was already about every number it is read for after the merge; it keeps its time and source.

## In which order is a merge written?
- `pg_contact_merge_write()`: refusals and groups, the kept contact's columns, the records (`pg_contact_holders_move()`), then the merged contacts' rows, `contacts` last. A merge that stops half way is finished by merging again.
- `merge_contacts()` holds a `GET_LOCK` and reads its rows again under it (`pg_contact_merge_reread()`), so the same merge sent twice does nothing the second time.
- Test: `tests/contact_merge_fill_test.php`.

Related: docs/memory/core/contact-holders.md, docs/memory/core/contact-merge-hunt.md
