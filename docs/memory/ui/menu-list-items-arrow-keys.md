---
name: menu-list-items-arrow-keys
description: Arrow keys, Home and End in panel menus whose items sit in <li> rows: Bootstrap 6 finds only direct .menu-item children, pgUI widens the lookup (pg_ui.js); the Home/End crash on a toggle
---

## Why did the arrow keys do nothing in most panel menus?
- Bootstrap 6's Menu (`_getItemsInMenu()`) takes items only as the menu's own children: `:scope > .menu-item` or a `.submenu`'s. Its own markup is `<div class="menu"><button class="menu-item">`.
- The panel's menus are lists, `ul.menu > li > .menu-item` (the account menu, the toolbars' Tools and New menus, the file manager's menus, the Workspace head menu). Down, Up, Home and End found no item; focus stayed on the toggle.
- Home or End on an open menu's toggle threw "Illegal invocation": the toggle sits in no `.menu`, so Bootstrap searched a null menu.

## What does pgUI do now?
- `assets/js/pg_ui.js`, once Bootstrap is ready, wraps `Menu.prototype._getItemsInMenu`: a null menu becomes the instance's menu; Bootstrap's own answer is kept when it finds items; else `:scope > li > .menu-item` (not disabled, drawn, visible). A nested menu's items stay out. Marked `pgListItems` so it wraps once.
- Pinned by `tests/pg_ui_menu_list_items_test.php`.

## Which menus are not lists of items?
- Sort on list screens and the quick note are small forms in a menu: Tab moves through them, the arrows are the fields'.

Related: docs/memory/ui/pg-ui-adapter.md, docs/memory/ui/own-menu-dropdown-keydown.md
