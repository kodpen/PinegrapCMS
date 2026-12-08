---
name: bug-hunt-areas-page-bulk-edit
description: Bug hunt of bulk page edit (2026-12-08): Pages list Modify Selected (edit_pages.php) and the File Manager bulk page panel; three faults fixed, what was read clean, what was left
module: page_bulk
---

## What was the area?
- Pages › Modify Selected and Delete Selected (`edit_pages.php`, dialog `pg_page_bulk_edit_dialog()`), the File Manager's bulk page panel (`pg_explorer_handle_pages_bulk_edit()` in `includes/explorer/handle_bulk_edit.php`, panel `openBulkPagesPanel()` in `view_folders.php`) and `includes/fn/page_bulk.php`.

## What did it fix?
- File Manager panel: setting Comments to the value a page already had wrote it again, counted the page as updated, added an audit row and moved Last Modified. `pg_page_bulk_decide()` now compares with the `comments` column `pg_page_bulk_fetch()` reads.
- File Manager panel: every allowed page was counted ("5 pages were updated" when 3 already had the value), audited and stamped, and a style the page already had was written again and marked the SEO score stale. Now only pages with something to write are written and counted; "No change detected." otherwise.
- File Manager panel: a refusal ("Access denied for …") replaced the count, so a partial run did not say how many pages changed, and sitemap asked on for noindex pages or unlisted types said nothing. Now count, left-alone sentences (`pg_page_bulk_left_alone()`, shared with Modify Selected) and refusals together.

## What was read clean?
- Modify Selected: folder check, draft kept, style rule, preview theme styles, tally and notice; Delete Selected: missing pages, Recycle Bin, submitted forms, cleanup tables (same as `edit_page.php`).

## What was left, and why?
- The File Manager panel writes styles to the page while a theme is previewed; Modify Selected writes them to the preview. The page screen also writes the page, so this is not called a fault here.
- A posted style id is not checked to exist or to be offered (visual-designer styles are left out of the pick list); only a crafted request by staff reaches it.
- Screen: the panel's controls did not change, only the toast text; no sandbox run.

Related: docs/memory/ui/page-bulk-edit.md, docs/memory/workflow/bug-hunt.md
