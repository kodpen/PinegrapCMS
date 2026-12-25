---
name: contact-holders
description: pg_contact_holders(): the one list of every place a contact id is kept, shared by merge_contacts() and the erasure; what the merge does with each, the ERP refusal, the drift test
module: contacts
---

## What is it?
- `pg_contact_holders()` (`includes/fn/contacts.php`): one entry a place: `column`, optional `table` (when the key is not the table) and `type` (column => `'contact'` for a column that also names other records), `merge`, `erase`. Decided in #2421 (a).
- Holders: `orders`, `forms`, `email_recipients`, `erp_accounts`, `opt_in`, `contacts_contact_groups_xref`, `consent_log`, `user.user_contact`, `ws_channels.contact_id`, `ws_channels.customer_id` (type contact), `ws_refs`, `ws_approvals`, `ws_ai_changes` (typed record columns), `ws_wtable_cells` (contact links inside `ws_wtable_rows.cells` JSON), `cart_quotes` (`commerce/cart-quotes.md`), `ws_events` (a visit's customer, erase `find`: set to 0; `workspace/workspace-visit-contact.md`).
- The visitor journey's four tables: `visitors/lead-journey.md`. Workspace flow runs (`flow`: ids inside JSON): `core/contact-holders-flow-runs.md`.
- Also `ws_personal_plans` (a person's own plan made for a customer, erase `find`: set to 0; `workspace/workspace-personal-plan-customer.md`) and `volunteers` (move, erase `find`: deleted; `core/volunteer-store.md`), `contact_tax_exemptions` (same).

## What does the merge do with each?
- `move`: `pg_contact_holders_move()` re-points the merged contacts' rows to the contact that stays, before they are deleted.
- `one` (`erp_accounts`): a group of duplicates where more than one contact has an ERP account is not merged at all (`pg_contact_merge_conflicts()`); `merge_contacts($contacts, &$refused)` counts it and both contact screens add a notice. One account only: re-pointed.
- `cells` (`ws_wtable_cells`): `pg_contact_holders_move_wtable_cells()` narrows rows with `LIKE '%:id,%'`/`'%:id}%'`, the pure `pg_contact_wtable_cells_moved()` re-points only `{kind:'contact', id}` links (a deleted column's leftover cell read as a link; person cells, `user_account` and `erp_account` links stay), each row written on its revision (+1, `updated_at`), re-read up to 3 times, no flow row event.
- `groups`: `pg_contact_merge_groups_write()`. `keep` (`consent_log`): left as it is, proof of what that record answered; an SMS refusal is recorded again for the kept contact. `survivor` (`user`): a contact a user holds always stays.
- Tables a site may not have yet are skipped through `pg_schema_has()`.

## How is erasure tied to it?
- `erase`: `find` = `pg_privacy_erase_tables()` finds the table by `contact_ids`; `scope` = through `pg_privacy_erase_scope()` or the users; `none` = Workspace records, not reached (`core/personal-data-erasure.md`). The erasure keeps its own table list (per-table delete/anonymise fields); the test keeps the two in step.

## What does the test check?
- `tests/contact_holders_test.php`: every `contact_id` / `user_contact` column of the stock dumps and of every migration (`CREATE TABLE`, `install_add_column()`) is a holder and the other way round; typed holders name existing columns; the `find` holders equal the erasure's `contact_ids` tables. A new table with `contact_id` fails it until it is listed.
- Not covered by the test: a typed column under another name (`record_id` with a new kind). Add it by hand.

## What about the ERP mirror?
- `mirror` (`erp_accounts`: `contacts.erp_account_id`, as `erp_account_link_contact()` keeps it): set on the contact that stays when the account moves to it. #2591 moved the account without it, so the survivor showed no account (fixed in #2620).

## Which columns does the merge read?
- `pg_contact_merge_select()`, one list for both merge screens (`core/contact-merge-columns.md`).

## Which audit lines?
- `core/audit-trail-contacts.md`: a delete line per merged contact, one `merge` line (#2620).

Related: docs/memory/core/contact-merge-columns.md, docs/memory/core/audit-trail-contacts.md, docs/memory/core/personal-data-erasure.md, docs/memory/workflow/decisions-made-product-11.md
