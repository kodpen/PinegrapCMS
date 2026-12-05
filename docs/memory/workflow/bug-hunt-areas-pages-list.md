---
name: bug-hunt-areas-pages-list
description: Bug hunt of the Pages list (view_pages.php, includes/fn/page_list.php, edit_pages.php, 2026-12-05, PR #13765): the mobile Style column fault fixed and what was read clean
module: page_list
---

## Which area was hunted?
- The Pages list on the list table driver: `includes/fn/page_list.php`, `view_pages.php`, `edit_pages.php` (views, sorting, paging, rows, Modify Selected, Delete Selected), 2026-12-05, PR #13765. The driver and the quick edit were hunted before (`bug-hunt-areas-list-table-quick-edit.md`).

## What did it fix?
- On the mobile view (Show mobile Page Styles), a page with its own desktop style, no mobile style and no mobile style up its folder chain showed its folder's desktop style in red. The site serves it in the page's own desktop style (`get_activated_style()`). `pg_page_list_inherited_style()` now takes the page's `page_style` before the folder's desktop style.

## What was read clean?
- Views: every condition parenthesised before the AND join; access-type views and a basic user's folders in SQL; archive view takes the Recycle Bin folders; RSS view grouped per page; an unknown or array filter falls back to `default`.
- Sort: the saved levels are cleaned against the view's columns (a Form Name sort is dropped outside the custom form view); the style sort is off while another theme is previewed.
- Bulk actions: the selection read with the list's own query and rights (search kept in a condition selection, 10,000 cap); Modify Selected counts only what was written; Delete Selected bins pages, deletes for good those already in the bin with the same cleanup as `pg_delete_page_record()`, skips pages deleted since, refuses pages with submissions.
- The SEO summary strip counts the same pages its linked views list.

## What was seen and left?
- The search box and the Style sort read the page's own style (`style.style_name`): a page shown as "Default: Blog" is not found by "Blog" and sorts with the pages without a style. Inherited styles are worked out in PHP per window, not in SQL.

Related: docs/memory/ui/page-list-paging.md, docs/memory/ui/page-bulk-edit-dialog.md
