---
name: bulk-edits-and-merge-hunt
description: Bug hunt of the bulk edits of orders, files, forms, pages and ERP invoices, the API and Workspace doors for many records, and Merge Contacts against every table
module: contacts, contact_merge_move
---

## What did the hunt mend (#23504)?
- Merge Contacts: an SMS refusal given at the checkout was lost with the merged contact, so marketing SMS went to the number again; a yes about the same number was lost too. The rule: `core/contact-merge-columns.md`.
- All Design Files, Edit Selected: a list opened before its folder was deleted or put in the Recycle Bin moved the files there, and they were gone from every list. The save is refused now, by `pg_upload_folder_open()`.
- A Workspace card of many product pictures or e-mail conversations whose request was killed in the middle of a row closed as "applied" with one row fewer and named none. The row is told now (`workspace/workspace-bulk-step.md`).

## What read clean?
- Orders: the list posts to `view_orders.php`, not to `edit_orders.php`; no time limit, more than 10,000 rows (500 labels) are refused, rows left out are named.
- Submitted forms (`submitted_form_list_edit.php`, `view_submitted_forms.php`), pages (`edit_pages.php`, `page_bulk.php`) and the end of `page_bundles_again.php`.
- ERP invoices, e-documents: each is checked before its call, 25 a press, the skipped and the left ones are named; a send without an answer is held as unclear, not sent again.
- Offers: `view_offers.php` has no bulk button.
- More fields than `max_input_vars`: the whole post is refused (`includes/fn/post_vars.php`), never cut in silence.
- API: stock and prices of many, products of a group, `/batch` (reads only). The other doors that move a file check its folder.
- Workspace: the bulk step of records, orders, reminders and tasks; the end of `scheduled.php` works one record a run.

## What did the merge of contacts show against the database?
- Two and five contacts, filled in every part, by e-mail and by phone, with a member account on one, two and three: every column with a contact id was held against the state before. No live record points to the contact that went.
- The old id stays only in history: `audit_log`, `membership_activations`, `consent_log`. Rows go only where one per contact is allowed: e-mail permission, group membership, score.
- Points and credit stay with the account, whose contact always stays. One refusal of e-mail makes the kept contact refuse.

## What is left?
- A merged contact's checkout yes about a number other than the kept contact's own is not carried when the kept one has its own yes: fewer SMS, never more.
- A refusal about a number the kept contact does not carry no longer counts when a third contact with that number said yes.
- Not read: `bulk_reach.php`, `bulk_sources.php`, `bulk_variant_sets.php`, and the Undo of `bulk_work.php`, all in `includes/workspace/`.

Related: docs/memory/core/contact-merge-hunt.md, docs/memory/workspace/assistant-bulk-cards-hunt.md
