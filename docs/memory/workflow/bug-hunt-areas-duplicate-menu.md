---
name: bug-hunt-areas-duplicate-menu
description: Bug hunt of Duplicate Menu (duplicate_menu.php, includes/fn/menu_duplicate.php), 2026-12-06, #14025: two faults fixed, what read clean, what was left
module: menu_duplicate
---

## What was looked at?
- `duplicate_menu.php` whole (gate, token, id check, name, menu and item copy, notice, redirect), `get_unique_name()` for menus, `pg_menu_tree()` and `pg_menu_tree_flatten()` for the order the site prints. Test: `tests/menu_duplicate_test.php`.

## How is a menu copied now?
- `pg_menu_duplicate()` (`includes/fn/menu_duplicate.php`, loaded by `require_once`) reads the menu and its items once, makes the new menu row, then copies each item the menu prints, parents first, each under the copy of its parent (`pg_menu_duplicate_copy()`). Inserts go through `db_q()`, which does not stop the request on a failure.
- An item the original never prints (its parent gone, a parent loop) is not copied.

## What was fixed in #14025?
- A failed item insert stopped the request with an error page (`db()` is fatal) and left the new menu with part of its items. Now the new menu and its items are deleted and the screen says "The operation failed.".
- Items were read `ORDER BY sort_order` only; siblings sharing a sort order got new ids in the database's order, and the site prints ties by id, so the copy could print them in another order. Now sort order, then id.

## What read clean?
- Designer gate (`validate_area_access($user, 'designer')`, menus have no folder or site rights), the token (`validate_token_field()` before anything is read), the id check (missing, unknown, array: 404), the name (`get_unique_name()`, cut to 100 characters before the `[n]` suffix), every column of `menus` and `menu_items` copied, links to pages kept (the copy points to the same pages), regions that place the menu not touched, the notice and log text through `lang()`.

## What was left, and why?
- `from` or `send_to` sent as an array (`?from[]=x`, a hand-made URL) makes `urlencode()` fail after the copy is made; the same pattern is in `edit_menu.php`, so it was left to that screen's own fix.
