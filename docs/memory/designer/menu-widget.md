---
name: menu-widget
description: Menu widget (menu_region, #1781): a classic menu region in the designer; items stay in the menu screen; menu.children lists, row tokens, current item, access, window, edit chip, gaps.
module: widgets_lists_menu, widgets_menu
---

## What is it?
- Kind `menu_region` (`includes/fn/widgets_menu.php`; not `menu`, the region node's type), label "Menu". `cfg.menu_name` names the menu as `<menu>name</menu>` does; a new widget takes the site's first menu.
- The items stay in `menu_items`, edited in the menu screen by managers and the users of `users_menus_xref`. The widget reads them on every request through `pg_menu_tree()` (which now also reads `link_page_id`).

## How are the levels drawn?
- The main loop repeats the top-level items. The sub-items of a row are a list, source `menu.children` (family `menu`, key `__menu_item_id`, `includes/fn/widgets_lists_menu.php`); a list in its row draws the level below (four lists deep at most, [[widget-lists]]). Outside the main loop the key reads `0`, so a list there lists the top level.
- The renderer publishes every level at once (`pg_sw_list_menu_rows()`: parent id => rows); the list pass reads them, no query is added.

## What does a row hold?
- `__menu_item_name` (first: A to Z sorts by it), `__menu_item_id`, `__menu_item_url`, `__menu_item_target`, `__menu_item_rel`, `__menu_item_has_children`, `__menu_item_is_current`, `__menu_item_holds_current`; the last three are `1` or empty, for conditions (`show_if` in the main loop and in lists alike, `eo_visible_if` in lists too: [[widget-list-flags]]).
- Address: the page's (`OUTPUT_PATH` + page name), else the URL, else `#`. Window: `_blank` for "New Window" on an item that links somewhere. `pg_mw_stamp_targets()` puts `^^__menu_item_target^^` in the target prop of every link bound to `__menu_item_url` without one; an empty target is dropped from the main loop's markup, a list row keeps `target=""` (the same window). The rel the same way: `^^__menu_item_rel^^`, `noopener` for a new window (`pg_menu_link_rel()`, #11428).
- Current item: `pg_menu_shown_current_id()`, as the classic menu marks it (`data/menu-tree-queries.md`); the items above it hold it. Names translated with `pg_tr_text()` on a page in another language.

## Who sees which item?
- As `get_menu_content()`, through `pg_menu_item_shown()`: an item linked to a deleted page is left out; one with security on, or linked to a page in the Recycle Bin or the drafts folder (`pg_menu_page_offline()`), is left out with everything under it when the visitor may not view the page (`check_view_access()`; a manager may). #11428. Flags `has_menu_items` / `no_menu_items`.

## What does the starter look like?
- A Bootstrap navbar: toggler, collapse, `ul.navbar-nav` with `smartActive` (the link to the page shown gets `active` and `aria-current`), an item with sub-items as a dropdown whose menu is a `menu.children` list, the third level a list under its item (#18877). No Messages block (`_SW_NO_MESSAGES`; the server names it `menu_region`).

- Its plain top-level link had its condition in the place of its bindings: every such item read "Menu item" and led to `#`. `pg_mw_heal_starter_links()` mends saved trees as they are drawn (#18877).
- An item's `#anchor` is held out of the row suffix of ids (`pg_mw_hold_anchors()`, `pg_mw_open_anchors()`).

## Edit chip?
- On the front end, for a manager or a user granted the menu (`pg_mw_can_edit_menu()`), a chip opens `view_menu_items.php` for that menu.

## What is left out?
- The menu's effect (pop-up, accordion), its `class` and `active_item_class` and the item `class` column: the design gives the look. A parent with sub-items is a dropdown toggle, not a link. A `<menu>` region node becomes this widget with "Make designable" ([[region-node-to-widget]]).

## How is a page item's address built?
- `OUTPUT_PATH` plus the page name through `encode_url_path()`, as the classic menu links it: a page name may hold `#`, and one saved before #8984 `?`, `%` or `+` (`ui/page-name-address-characters.md`). The menu sequences encode their links the same way.
