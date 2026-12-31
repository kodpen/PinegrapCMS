---
name: content-translation-menu-items
description: A saved menu item opens a "Translate on save" update for its menu: scope menu:<menu id>, only a menu a translatable page shows, which saves call it, which do not (#18883)
module: translate
---

## What happens when a menu item is saved?
- `pg_tr_owner_auto_saved('menu', <menu id>, <user id>)`: the owner is the menu, not the item, as in `translation_uses` (`owner_type` `menu`, the item id in `node_id`). The scope is `menu:<menu id>`.
- Items are saved one after the other under that one scope, so `pg_tr_auto_update()` opens a further job while one is open, with only the texts no open job of the scope carries: no name waits for a later save and none goes to the engine twice. A form's records do the same, other scopes open none meanwhile ([[content-translation-jobs-duplicates]]).
- `pg_tr_extract_owner()` reads the menu's item names again (`pg_tr_extract_menu()`); only names without a translation go into the job.

## Which menus enter?
- Only one a translatable page shows (a `page_ref` row with `node_id` `menu`, `pg_tr_menu_shown()`), directly or through a shared component. `pg_tr_uses_prune()` removes the uses of any other at each full scan, so its names would be sent to a paid engine for nothing. A menu placed on a page later is read by that page's save.

## Which saves open an update?
- Create Menu Item, Edit Menu Item's Save, the API's `POST /menus/{id}/items` and its item update, the Workspace's menu item change (`ws_change_write_menu_item()`: create and change).
- Not: a delete, Save Order (`sort_menu_items`), Duplicate Menu: no new text, or the copy is on no page yet.

## How does Activity name it?
- "Menus" (`pg_tr_activity_scope_label()`). The menus have no group of their own on the Translations screen: their names are listed with the pages that show them.

## Tests?
- `tests/translate_menu_items_test.php`.

Related: docs/memory/core/content-translation-owner-save-jobs.md, docs/memory/ui/menu-item-shared-form.md
