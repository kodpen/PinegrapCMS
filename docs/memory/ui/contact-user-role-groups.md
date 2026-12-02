---
name: contact-user-role-groups
description: A User (role 3) keeps every contact in one of their groups on the contact card, the list's groups cell and Organize Selected; a rule-filled group of theirs counts
module: contact_list
---

## What keeps a User's contact within their reach?
- A User (role 3) reaches a contact only through a group they may edit (`validate_contact_access()`). Every path that takes a contact out of groups leaves it in at least one of theirs.
- Contact card (Create, Edit): `pg_contact_form_keeps_a_group($user, $groups, $post, $may_edit, $kept_by_rule)` refuses "Please select at least one contact group for the contact." on the groups card.
- The list's Contact Groups cell: the same check in `pg_contact_quick_groups_write()`.
- Organize Selected: `pg_contact_list_organize_removals()` (pure, `includes/fn/contact_list.php`) gives a contact's removals only when a group of theirs is left after them, else none; the screen counts those contacts in a warning ("… were not taken out of their groups …"). Before the Contacts list and Edit Contact bug hunt PR, Organize removed the contact from its last group and the User lost it.

## Why does a rule-filled group count?
- A group filled by rules has no switch on the card and no hand path changes it (`core/audiences-doors.md`), so the contact stays in it. `pg_contact_form_rule_group_kept()` (pure) over `pg_contact_form_rule_group_ids($contact_id)` passes it as `$kept_by_rule`.
- Before: a User who reached a contact only through such a group could not save any change on Edit Contact (not even a phone): the group check saw no ticked group.

## Tests?
- `tests/contact_form_test.php`: `test_contact_form_rule_group_keeps_the_contact`; `tests/contact_list_test.php`: `test_contact_list_organize_removals_keep_a_group`.

Related: docs/memory/ui/contact-form-checks.md, docs/memory/ui/contacts-organize-dialog.md, docs/memory/ui/list-table-quick-edit-contacts.md
