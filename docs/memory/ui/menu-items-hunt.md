---
name: menu-items-hunt
description: Bug hunt of the menu items screens (2026-12-18): Delete stays inside the item's menu, its log names the stored item; what read clean after the site menus hunt, what was left
---

## What was read?
- `view_menu_items.php` (list, Sort Items tree, keyboard grips, Save Order), `add_menu_item.php`, `edit_menu_item.php`, `includes/forms/menu_item_form.php`, `pg_panel_sort_menu_items()`, `get_menu_item_options()`, `pg_menu_tree()`, `pg_menu_tree_flatten()`, `get_menu_content()`, `get_menu_sequence()`, the Menu and Menu Sequence widgets (`widgets_menu.php`, `pg_sw_list_menu_rows()`). The earlier hunt of the same area: `site-menus-hunt.md`.

## What was fixed?
- Edit Menu Item's Delete read the items under the item by `parent_id` alone, in every menu, one query per item. An item of another menu that names one of them as parent (old data: the site counts such children, `data/menu-tree-queries.md`) was deleted with it, and the Summary's Submenu Items counted it.
- Now `pg_menu_item_subtree_ids($item_id, $parent_of)` (pure, `tests/menu_item_form_test.php`) walks the menu's own items read in one query, a parent loop ends, and one `DELETE … IN (…) AND menu_id` removes them; the count is limited to the menu. The external API already deleted inside the menu.
- The delete's activity log line named the posted Name field, which Delete does not validate (`formnovalidate`): a cleared or retyped name was logged. It names the stored item now.

## What read clean?
- Gates: `validate_user()` + role 3 per menu on all three screens and Save Order; the token on every form and on `sort_menu_items`; the id gate (POST on submit, GET on the form).
- Escaping: item names in the list, the tree's grips (`aria-label`), the Position labels (escaped once), the parent options, the site's links, classes and edit pencils; URLs refused by `pg_menu_item_url_problem()`.
- Nesting: own subtree never offered as parent and refused when posted (`pg_menu_item_parent_allowed()`), Save Order refused on a stale or looping tree (`menu-items-sort-order.md`), Position kept on ties, a new parent puts the item last.
- Empty input: missing name refused, list posts refused (`pg_request_refuse_lists()`), unchecked Enable Security saves 0.

## What was left?
- Sort Items drops only into levels the tree already has: an item without sub-items cannot take one there (mouse or keyboard); its Parent Menu Item select can. The keyboard hint says so.
- Deleting an item leaves a gap in its level's sort order; the site and the screens order by sort order then id, so nothing shows it.
