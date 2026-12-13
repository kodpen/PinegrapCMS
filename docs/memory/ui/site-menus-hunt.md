---
name: site-menus-hunt
description: Bug hunt of site menus (2026-12-13, #15326): menu and item screens, the classic menu and the Menu widget on the site; three faults fixed, one issue, what read clean, what was left
---

## What was read?
- The screens: All Menus with its quick edit (`view_menus.php`, `includes/fn/menu_list_edit.php`), Create Menu and Edit Menu Properties (`includes/forms/menu_form.php`), the menu items screen with Sort Items (`view_menu_items.php`, `pg_panel_sort_menu_items()`), Create and Edit Menu Item (`includes/forms/menu_item_form.php`).
- The site: `get_menu_content()`, `pg_menu_tree()`, `pg_menu_item_shown()` (`includes/fn/content.php`), the `<menu>` and `<menu_sequence>` tags in `get_page_content.php`, `get_menu_sequence()`, the Menu and Menu Sequence widgets (`widgets_menu.php`, `widgets_lists_menu.php`), `software.init_menu()` in `frontend.src.js`, a menu name in a library item (`designer_library.php`). The API and Duplicate Menu had their own hunts (`api/api-menus-hunt.md`, `data/duplicate-menu-hunt.md`).

## What was fixed?
- Edit Menu Item's Position select: siblings of the same name shared one option; an item below the first of them saved at Top (`menu-item-shared-form.md`).
- A classic menu's item pencils showed to users not granted the menu and opened Access denied (`data/menu-tree-queries.md`).
- The menu items screen named nothing when the site leaves an item out for its page (deleted, Recycle Bin, drafts) (`data/menu-tree-queries.md`).

## What became an issue?
- #15324: in an Accordion menu in edit mode, the pencil of an item with sub-items toggles the sub-items (`li:has(ul) > a` takes the pencil). `frontend.src.js` was held by #15321, which fixes it.
- Renaming a menu empties every `<menu>` tag, region node and widget that names it, with no warning: owner decision, stays as it is (#15325 closed, `workflow/decisions-made-product-222.md`). Not a fault for a later hunt.

## What read clean?
- Rights: designer gate on the menu screens, role 3 per menu (`users_menus_xref`) on items, Sort Items and the widget's edit chip. Name rule, 100 characters and uniqueness on create, edit and quick edit; classes 255.
- Parent checks (`pg_menu_item_parent_allowed()`, `pg_menu_item_sort_plan()`), URL refusal, recursive delete, menu delete with items and grants.
- Site: printing order (sort order, then id), current item (first by id), holds-current, translated names, offline and secured pages with their subtree, noopener, encoded page addresses, a duplicate's name (dash suffix, so `#software_menu_<name>` stays a valid selector).

## What was left?
- A Pop-up menu opens only on hover or focus: a parent item that links somewhere may be hard to open on a touch screen. Not checked on a device.
- An item row made with timestamp 0 shows 1969 in Created and Last Modified; the screens always stamp the time, so only hand-made rows show it.
