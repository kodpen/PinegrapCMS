---
name: menu-tree-queries
description: Classic menus (get_menu_content(), get_menu_sequence()) read a menu once per request through pg_menu_tree(): two queries, printing order, children counted across menus, what the output must keep
---

## How is a classic menu read?
- `pg_menu_tree($menu_id)` (`includes/fn/content.php`): every item of the menu in one query (`ORDER BY sort_order, id`, with the linked page's name and folder), then how many items sit under each of them in a second (`GROUP BY parent_id`, any menu). Kept in a static for the request, so a menu printed twice, or on every page a command-line render loops over, is read once. `pg_menu_tree_from_rows()` groups the rows by parent.
- `get_menu_content()` (the `<menu>` tag of classic pages and custom layouts) and `get_menu_sequence()` (`<menu_sequence>`, `includes/fn/designer.php`) walk the tree; neither runs a query per level or per item. PR #666.
- Before, every level was a query and every shown item asked `COUNT(*)` of its children. Sandbox, starter site, 139-item menu (2026-10-19): 168 `menu_items` queries per page view, then 3, now the two (the current item is read from the tree).

## Which item is the current one?
- `pg_menu_shown_current_id()` (`includes/fn/widgets_lists_menu.php`), for the classic menu and the widget: the first by id, of the items the visitor sees, that links to the page (#18877). Before, a hidden item with a lower id left the menu unmarked and an accordion closed.

## What must the output keep?
- Byte for byte the old one: compared on the sandbox over every menu, the current item at the top, middle and end, edit mode, sub-menus drawn alone, the sequence and its second call, and a menu with ties, a hidden subtree, an orphan, an accordion and a child in another menu.
- Children are counted across menus and before security: an item whose only children belong to another menu, or are all hidden from the visitor, still gets the `parent` class and an empty `<ul></ul>`, and an accordion gives it no link.
- Ties in `sort_order` print by id (the per-level query left them to the database, which gave them by id).
- Security (`check_view_access()`) is asked per item while drawing (`pg_menu_item_shown()`), not kept in the tree; the sequence does not ask it but leaves out an offline page (Recycle Bin, drafts). A deleted page's item is left out, and a "New Window" link carries `rel="noopener"` (#11428): the output differs from before only there.
- `get_menu_sequence()` keeps its global `$page_names_in_menu_sequence`: a second call in the same request adds only pages not seen yet, so a second `<menu_sequence>` of the same menu prints nothing.

## How does the panel list a menu?
- `view_menu_items.php` (the menu items screen) reads every item of the menu in one query (`ORDER BY sort_order, id`, same columns and user joins) and lists it through `pg_menu_tree_flatten()` (`includes/fn/content.php`, pure, `tests/menu_tree_test.php`): depth first from parent 0, `level` 1 at the top. Before, every level was a query and every item asked `COUNT(*)` of its children. PR #8524.
- The list is the old one: the count only decided whether to descend, and the descent read this menu's rows. An item whose parent is not in the menu is left out; an item met twice (a parent loop) is listed once.
- The drag-drop order list (`build_sortable_html()`) was already one query; its ties now also order by id.
- The same query joins `page`: the Link cell shows "Page deleted" or "Page not published" (Recycle Bin, drafts) through `pg_menu_item_link_note()` (`includes/fn/content.php`, tested in `tests/menu_tree_test.php`) for an item the site leaves out with its sub-items (#15326). Before, a deleted page gave an empty cell.

## Who gets the pencils of a classic menu?
- `get_page_content.php` draws a `<menu>` region in edit mode (each item's pencil to Edit Menu Item, the menu's frame to its items screen) only for a manager or a user granted the menu (`$menu_editable`). Before, every user in edit mode got the item pencils, which opened Access denied (#15326).
