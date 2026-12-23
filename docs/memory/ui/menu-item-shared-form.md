---
name: menu-item-shared-form
description: The menu item create and edit screens share includes/forms/menu_item_form.php
---

## Where is the menu item form?
- `includes/forms/menu_item_form.php` (gate `PG_FUNCTIONS_DIR`). `add_menu_item.php` and `edit_menu_item.php` stay at the root and `require_once` it.
- `pg_menu_item_form_cards($liveform, $form)` prints the form column (Menu Item, Link Menu Item To, Classes cards) and the sticky status column (`ui/edit-screen-wide-layout.md`); `pg_menu_item_form_layout($cards, $buttons)` wraps them with the sticky save bar. `$form` keys: `parent_id_options`, `extra` (after the parent: edit's Position select), `menu_name`, `menu_url` (escaped), `status` (extra Summary rows).
- The Summary shows the menu (linked to its items screen; the old "Menu: …" line above the form left), what the item links to (the page field's text, else the URL, else "Nothing", kept live by the screen script) and the link target; edit adds `pg_menu_item_form_children_status()`, the count of items directly under it, because Delete removes them too.

## How is a stored page kept?
- Page is a page picker field (`picker-page-fields-screens.md`): a stored page in an archived folder or one a role 3 user cannot edit is shown marked and posted unchanged. Before, the select dropped it and a plain Save wrote `link_page_id = ''`.
- `pg_menu_item_form_link($post)` returns `link_page_id` / `link_url`: a chosen page wins and blanks the URL; the URL is trimmed.
- `pg_menu_item_form_last_sort_order($menu_id, $parent_id)` is the sort order that puts an item last on its level (1 on an empty level); create uses it for every new item, edit when the parent changed.
- `pg_menu_item_form_touch_menu($menu_id, $user_id)` stamps the menu's last modified columns.

## Which URLs does the URL box refuse?
- `pg_menu_item_url_problem($url)` returns '' or the message: spaces and control characters (`[\x00-\x20\x7f]`, after trim), any scheme but http, https, mailto and tel, a leading `//`, any backslash. Paths, `?query` and `#anchor` pass.
- Why: the classic menu prints the box as `href`, so a role-3 user could plant `javascript:`.
- Both screens call it when no page is chosen; the API (`api_menu_link_url_or_fail()`) and the Workspace share it. Only new saves are checked. Another scheme (sms:) is a product question.

## How is a URL stored?
- Whole, by `pg_menu_item_url_stored($url, PATH)` (#18877; panel, API, Workspace): `about-us#team` gets the site's path, `www.` gets `https://`. `/x`, `#x`, `?x`, `{path}x`, `./x` and full addresses stay.
- A row stored before stays as it is; every reader makes it whole with `pg_menu_item_url_whole()` (`widgets_lists_menu.php`, #18884): the classic menu, the Menu widget, the API's `url` (`link_url` is the stored text), the Prototype view, the File Manager's "Where used". One that leads right stays letter for letter. No migration, no backfill; the item's form shows what is stored.

## Which parent and target does a save accept?
- `pg_menu_item_parent_allowed($menu_id, $item_id, $parent, $lookup)`: 0, or an item of the same menu outside the item's subtree (walks up, max 1000 steps). A posted child as parent stored a cycle that hid the subtree. `pg_menu_item_form_link_target()` keeps only `New Window`, else `Same Window`. Classes over 255 characters are refused.

## What stays in the screens?
- Create: the menu lookup and role-3 check, the INSERT, redirects.
- Edit: the not-found guard, `pg_menu_item_form_stored()` for the form and `item_was` (`menu-changed-live-site-hunt.md`), delete (the item and its sub-items inside the menu, `pg_menu_item_subtree_ids()`, `menu-items-hunt.md`), the UPDATE and the reorder of the level. The Position options come from `pg_menu_item_form_position_options()`: keyed by id, because two siblings of one name shared a label key and the item was saved at Top (#15326).

## Why this pair?
- PR #2539. Measured: add 273 and edit 446 lines, about 198 shared, the largest one no open PR touched (product group, arrival date and zone were held). Tests: `tests/menu_item_form_test.php`.
