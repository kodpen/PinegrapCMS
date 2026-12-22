---
name: person-records-read
description: pg_person_records(): one read of a person's contact, users and current accounts, narrowed to the viewer (a closed row is its kind only); its callers and what the Connected records card adds
module: person_records
---

## What reads the records tied to one person?
- `pg_person_records($type, $id, $viewer)` in `includes/fn/person_records.php` (PN1 of the plan `features-merged-2`). `$type` is `contact`, `user_account` or `erp_account`. It answers `contact` (a row or null), `users` and `accounts` (rows); null when there is no such record, or for an account while the ERP is off.
- The record it was started from is among the rows, marked `own`. The ties go through the contact: `user.user_contact` and `erp_accounts.contact_id`. At most 3 users and 5 accounts, active accounts first.
- `functions.php` does not load the module; a screen that needs it writes `require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_records.php')`, as `includes/workspace/customer.php` does.

## What does a row hold?
- Always `type`, `kind` (the translated word), `own`, `known`. A row the viewer may not see holds nothing else: no id, no name, no url.
- Seen: `id`, `name`, `url`; a contact also `company`, `email`; a user `email`, `role`; an account `account_kind`, `status`, `balance` (minor units, positive when the account owes). With no name of its own a record goes by kind and number.
- `url` is empty when the row is seen but its screen would refuse: a manager sees another manager's username without a link (`pg_can_open_user()`).

## Whose right does each row ask?
- Contact: the contacts right, and for the user role a contact group given to them (`pg_person_contact_open()`, the rule of `pg_can_open_contact()` asked of the viewer passed in). User: the users right (roles 0-2). Account: the ERP right.
- The viewer is `pg_person_viewer($user)` on a panel screen and `ws_viewer()` in the Workspace. The rights are read from the viewer, never from the role alone: an API key narrows them below the role of its owner.

## How is a contact named to an ERP clerk without the contacts right?
- Decided for the ERP side: a contact linked to an account is shown to that clerk by name. The caller adds `'linked_contact_name' => true` to the viewer and starts from the `erp_account`. The row is then `known` with a name, `id` 0 and no url, company or e-mail; a contact that has only an e-mail address is called "Contact".
- Nobody sets it yet: Edit Account and the ERP drawer do in PN3. The Workspace never does, so nobody there sees more.

## When is pg_person_rows() used instead?
- It is the same read before the viewer is asked, for code that goes on by the ids. `ws_customer_identity()` needs every tie, seen or not, to read a summary. Its rows are never shown or sent; pass them to `pg_person_records()` as the fourth argument to save the second read.

## What does the Workspace take from it?
- `ws_customer_links()`: the tags of the ties the reader may see, which `ws_refs_resolve()` turns into chips. `ws_customer_tie_tokens()`: every tie, for the summary's own reads. Compared on a sandbox before and after for ten viewers and 18 records, ERP on and off: the same answers.

## What does the card on Edit Contact and Edit User still need?
- The photo and the member number are not read: add their columns to `pg_person_rows()` and the fields to the contact row.
- Edit Contact names the linked user to a person with the contacts right only; this read gives them the kind. The card's step has to say which it keeps.
- The card is not built here. What the panel builds twice today: [[person-records-merge-proposal]], [[person-records-merge-census-links]].
