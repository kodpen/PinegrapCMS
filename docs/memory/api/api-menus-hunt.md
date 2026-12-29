---
name: api-menus-hunt
description: Bug hunt of the external API's menus (2026-12-05, #13645): includes/api/resources/menus.php, rights, item order and nesting, links; no fault fixed, what read clean, what was left
---

## Which area was hunted?
- `includes/api/resources/menus.php` and its rows in `api_schema()`: `menus.list`, `menus.get`, `menus.create`, `menus.update`, `menus.items.create`, `menus.items.update`, `menus.items.delete` and its `_post` twin. Compared with the panel's `add_menu.php`, `edit_menu_item.php`, `add_menu_item.php`, `view_menu_items.php` and the site's `get_menu_content()` / `pg_menu_tree()`.

## What did the hunt fix?
- Nothing: no fault was found that a user meets. The PR holds this file only.

## What read clean?
- Rights: every route needs `pages:read` or `pages:write`, which only roles 0 to 2 hold (`api_owner_scopes()`), so the user role's per-menu grants (`users_menus_xref`) never come into play. `menus.create` and `menus.update` also need an owner of role 0 or 1 (`api_menu_designer_or_fail()`), as `add_menu.php` and `view_menus.php` gate on 'designer'. The item screens set no field apart for designers, so a manager may set an item's class through the API too.
- Menu name: letters, numbers and dashes, at most 100, unique by the column's collation (409 `name_taken`), never renamed or removed through the API; the panel's rule (`pg_tag_name_error()` for a new name).
- Item order: `api_menu_item_reorder()` renumbers one level 1, 2, 3 by `sort_order, id`, as `pg_menu_tree()` draws; `after` must be a sibling under the parent the item ends up with; a move without `after` goes last; the old level is renumbered after a move and after a delete.
- Nesting: a new parent must be an item of the same menu and not the item or one under it (walk up, 1,000 steps); a delete removes the subtree inside the menu (`removed` counts it).
- Links: page and url are exclusive, except that the `url` an item answers, sent back, keeps its link (#23532); a page in the Recycle Bin or Drafts is refused; an address passes `pg_menu_item_url_problem()`, shared with the panel. Text limits match the columns (name 100, link_url 255, class 255).
- Dry run stops after every check; JSON `false` reaches `new_window` and `security` as false (router `bool`).

## What was left?
- `items_count` in `menus.list` counts every row of the menu, while `GET /menus/{id}` lists only the items the site can reach (an item under a removed parent is skipped), so the two can differ on old data.
- An item whose page was deleted for good is listed with its old `page_id`, `page_name` and `url` null; the site does not draw it. No field says so.
- `menus.items.update` has no GET twin, so `If-Match` is ignored there (`api/api-if-match.md`).

Related: docs/memory/workflow/bug-hunt.md
