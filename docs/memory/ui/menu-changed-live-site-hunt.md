---
name: menu-changed-live-site-hunt
description: Bug hunt of a menu changed on a live site (2026-12-23, #18877): two editors on one menu, addresses, the current page, the Menu widget's ready layout; what was left
---

## What was walked?
- An editor adds, moves and deletes items while a second person edits the same menu; pages of the menu renamed and made members only; every kind of address; the site's second language; the Menu widget on a phone and by keyboard. On a sandbox with two languages and a menu of three levels. Earlier: `site-menus-hunt.md`, `menu-items-hunt.md`.

## What was fixed?
- Delete removed a branch another editor had moved under the item after the screen was drawn. The form posts `items_under`; new ones stop the delete, with their names, until Delete is pressed again (`pg_menu_item_unseen_ids()`).
- An edit form opened earlier put a moved item, an old link or an old name back. It posts `item_was` (JSON); `pg_menu_item_form_keep_unmoved()` puts each field nobody moved on it to what is stored now. The page and the URL are one link; a position stays with its level.
- Save Order of an older screen undid another editor's moves: `menu-items-sort-order.md`.
- `about-us#team` opened `/blog/about-us` from a post, `www.example.com` a missing page of the site: `menu-item-shared-form.md`, "How is a URL stored?".
- The current page was marked nowhere when a hidden item with a lower id linked to it: `data/menu-tree-queries.md`.
- Menu widget: the ready layout's plain links read "Menu item" and led to `#`; an item's anchor got a row suffix; the third level was not drawn: `designer/menu-widget.md`.

## What read clean?
- A page renamed (the item follows its id), made members only (with security the item goes, without it the link leads to the sign-in), in the Recycle Bin, in drafts and back; items linked with a query, `{path}`, a file, a product group, another site, a new window; the language prefix on each of them; an address that already has the prefix.
- A save of an item and Save Order both raise the page cache's generation, so a visitor sees the new menu at once.
- The widget's menu button, dropdown, arrow keys and Escape at 1,440 and 390 px, light and dark; a name of 100 characters, forty items under one.

## What was left?
- A new or renamed item is not sent to "Translate on save" (#18883).
- Rows stored before with an address without its start stay until the item is saved (#18884).
- An item's typed address does not follow a page rename (`platform/page-rename-follow.md`).
- Not walked: copying a page, the sitemap beside the menu, a real phone.

Tests: `tests/menu_item_form_test.php`, `tests/menu_widget_test.php`.
