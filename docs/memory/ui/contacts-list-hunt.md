---
name: contacts-list-hunt
description: Bug hunt of the Contacts list (2026-12-17, #16125): Organize Selected's Select All ids, Organize into a deleted group, merge of contacts without an address; what read clean
module: contact_list
---

## What was fixed?
- Organize Selected's two Select All switches were `multiselect-checkbox-checker-0/1`, the id the advanced filters' groups list already carries. With the filters open, the dialog's "Select All" label ticked the filters' switch instead. They are `organize_groups_checker_0/1` now (`view_contacts.php`).
- Organize Selected added contacts to a group deleted while the dialog was open: rows for a group id nobody has, and the contact showed in no group yet dropped out of [None]. `edit_contacts.php` keeps the add ids through `pg_contact_list_existing_group_ids()` (pure, `includes/fn/contact_list.php`).
- `merge_contacts()` paired contacts by address with no check that one was there: fed contacts without an e-mail address (a hand-built Merge request on another view, or a selected-rows merge), it merged them all into one. `pg_contact_merge_addressed()` (pure, `includes/fn/contacts.php`) drops them first, for both merge paths.
- Tests: `tests/contact_list_test.php` (`test_contact_list_organize_select_all_ids_are_its_own`, `test_contact_list_existing_group_ids`, `test_contact_merge_addressed_leaves_out_blank_addresses`).

## What read clean?
- Selected-row actions (Organize, Opt-In/Out, Delete, Merge Selected): ids resolved by `pg_contact_list_selected_ids()` with the list's own query, view and rights, so ids posted by hand outside the view are dropped; each action also asks `validate_contact_access()`. CSRF token on the list form and on the GET export/delete/merge form.
- A User (role 3): list, group picker, advanced filters, export, Delete All and the selection all limited to their groups (`pg_contact_list_clean_groups()`, the `[All]` condition); the duplicates view and merge refused.
- Search (`pg_list_search_where()`: LIKE escaped, Turkish I/ı folding), sort (codes mapped by `pg_contact_list_sort()`), paging (list table driver, id as the last order key).
- Rule-filled groups not offered nor changed by Organize; delete refusals for user/ERP holders and orders without an invoice (`core/contact-delete-refusals.md`).

## What was left?
- Delete (selected or all) by a User removes a contact that is also in another user's groups; orders keep the deleted contact's id. Both are behaviour, not changed by a hunt.
- Export and Delete All act on the view's filters, not the table's search box (the confirm text says "match the filters").

Related: docs/memory/ui/contacts-organize-dialog.md, docs/memory/ui/contact-user-role-groups.md, docs/memory/ui/contact-list-filters.md
