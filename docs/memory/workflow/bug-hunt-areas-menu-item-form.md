---
name: bug-hunt-areas-menu-item-form
description: Bug hunt of the menu item form (Create Menu Item, Edit Menu Item, includes/forms/menu_item_form.php, 2026-12-08): the four faults fixed, what was read clean, what was left
---

## Which area was hunted?
- `add_menu_item.php`, `edit_menu_item.php` and their shared form `includes/forms/menu_item_form.php`: link kinds, parent and position, label, a deleted or private page, the form sent back after a refused save, role 3 access, the token. Tests: `tests/menu_item_form_test.php`.
- The form links to a page or a URL only: there is no product, category or "none" kind and no per-item label translation, so those were not hunted.

## What did it fix?
- Edit Menu Item checked access on `$_REQUEST['id']` but saved and deleted `$_POST['id']`: where a cookie outranks POST (no `request_order`), a role 3 user with a cookie `id` naming an item of a menu they may edit could rename or delete an item of any menu. The screen now takes `$id` from POST on a submit, GET on the form, and reads nothing else (`core/record-gate-request-id.md`).
- A field posted as a list (`name[]=x`) logged "Array to string conversion" and saved "Array": both screens call `pg_request_refuse_lists()` after the token (`core/request-lists-record-forms.md`).
- Items sharing a sort order (they print by id, `data/menu-tree-queries.md`): the Position field took the item above by `sort_order <`, so it skipped tied siblings, often showed Top, and Save without a change moved the item. `pg_menu_item_form_id_above()` reads the level in the site's order (sort order, then id); the position list and the save's reorder break ties by id too.
- Create Menu Item preselected the parent of the item created last: the save keeps the posted fields in the session and the parent list was built before the form was cleared. It is now built after, so only a refused save brings the posted parent back.

## What was read clean?
- Address check (`pg_menu_item_url_problem()`), parent check (`pg_menu_item_parent_allowed()`, same menu, no cycle), link target limited to its two values, classes at most 255 characters, a chosen page blanking the URL in the screen script and on the server.
- A deleted page or one in a folder the user cannot open: the page picker shows "Page not found" or "A page in a folder you cannot open" with its note; the site leaves a deleted page's item out (`pg_menu_item_shown()`).
- A deleted record or menu answers "Record not found." (404); the token is checked before any write; the recursive delete ends on a stored loop.

## What was left, and why?
- The item's name is not checked against its 100-character column on the server (the box has `maxlength`); the session's `sql_mode` is not strict, so a longer hand-made post is cut, not refused. Not met through the screen.
- Enable Security without a page does nothing; the screen does not say so. A wording change, not a fault.
