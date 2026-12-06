---
name: bug-hunt-areas-menu-list-edit
description: Bug hunt of the All Menus list and its quick edit (2026-12-06, #14151): the three faults fixed, what was read clean, what was left
module: menu_list_edit
---

## Which area was hunted?
- The All Menus list (`view_menus.php`) and its quick edit, `includes/fn/menu_list_edit.php`: each field, the checks and save through the menu screen's own form code (`includes/forms/menu_form.php`), a unique name, a menu a page style or design shows, a row deleted meanwhile, the cell's rights, the list's sort and search after an edit. Behaviour: `ui/list-table-quick-edit-menus.md`.

## What did it fix?
- An edited row kept sorting by its old Last Modified time: the list sorts in the browser (Last Modified first by default) and `pg_menu_quick_saved()` dropped the cells' `data-pg-sort-value`; the answer now carries each cell's `sort`.
- The same value again was saved again: a new Last Modified, a "menu (…) was modified" Site Log line. `pg_menu_quick_same()` answers the row as stored and writes nothing.
- A change of effect, position or classes ran the name's check on the stored name: a menu named before the rule (a name with brackets or a space such as `main[1]`) answered every such change with "Please only enter English letters…" in that cell. `pg_menu_quick_checks()` runs the name's check for a name change only, the classes' length for a classes change only.
- Tests: `tests/menu_list_edit_test.php`.

## What was read clean?
- Rights: `(int) $user['role'] <= 1` before the token, as `validate_area_access()` 'designer' (role 3 with edit rights is refused there too); the answer is JSON before the screen's own check.
- A menu deleted meanwhile is "Record not found."; a rename is checked against other menus only (`id != ?`), the underscore rule reads the stored name; the driver's 100-character check matches the column.
- Classes posted as the chips post them (`pg_menu_quick_classes()`); the effect's answer redraws the positions' muting.

## What was left, and why?
- A rename leaves the page styles' and designs' `<menu>` tags on the old name, as `edit_menu.php` does (the API never renames for that reason, `includes/api/resources/menus.php`): the screen's behaviour, not the list's.
- Deleting a menu between the check and the UPDATE answers the save as done; the row then simply leaves the list on the next load. Too narrow a race for a change.
