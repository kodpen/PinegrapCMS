---
name: contacts-quick-edit-hunt
description: Bug hunt of the Contacts list's quick edit (2026-12-18): the groups cell merging with changes made elsewhere, its drawing after the row leaves the view, the group opt-in written as 0; what read clean
module: contact_list_edit
---

## What was fixed?
- The Contact Groups cell wrote its whole set back: a group added or removed since the list was drawn (Edit Contact in another tab, Organize Selected, another person) was undone by the next tick in the cell. `pg_contact_quick_groups_merge()` (pure) applies only what was ticked and unticked in the cell since it opened (`was`, `pg_list_edit_was()`) to the groups stored now; without `was` the set is written as before.
- With a group filter (or [None]) and Contact Groups shown, a tick that took the row out of the view left its groups cell blank. The answer now draws the cell from the groups the contact is in (`pg_contact_quick_group_names()`, pure, also used by `pg_contact_list_rows()`).
- `pg_contact_form_save_groups()` (Edit Contact and the cell) wrote an unticked group opt-in as `''`, stored as 0 with warning 1366; it binds `pg_contact_form_number_posted()` now.
- Tests: `tests/contact_list_edit_test.php` (`test_contact_quick_groups_merge_keeps_changes_made_elsewhere`, `test_contact_quick_group_names_as_the_list_draws_them`).

## What read clean?
- Groups a User may not see, and groups filled by rules, are never offered nor changed: the choices are `pg_contact_form_groups()` without rule groups, and the save skips any group `validate_contact_group_access()` refuses. A User keeps one of their groups (a rule group counts).
- A group ticked again keeps its stored opt-in row (an earlier opt-out stays), as the Edit Contact switch shows it.
- E-mail refused as on Edit Contact (`validate_email_address()`, empty allowed); emptying the last identity field refused; e-mail or opt-in change synced to the address's other contacts.
- The view comes from the edit URL's `filter`, the same one the page draws; the address views edit their own address's columns. Designer and Manager have the same rights; a User is refused the duplicates view.

## What was left?
- Text cells (name, e-mail, phone) still overwrite a change made elsewhere since the list was drawn, as most lists do.

Related: docs/memory/ui/list-table-quick-edit-contacts.md, docs/memory/ui/contacts-list-hunt.md
