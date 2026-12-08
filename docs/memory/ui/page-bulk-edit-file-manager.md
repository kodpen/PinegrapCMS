---
name: page-bulk-edit-file-manager
description: File Manager bulk page panel: only pages that get a new value are written, counted and audited; its answer is count, left-alone sentences, then refusals
module: page_bulk
---

## What does the File Manager panel count and say?
- It reads the page's own styles (`pg_page_bulk_fetch($id, 0)`), so a style the page has is no change, and tallies with `pg_page_bulk_tally()`. A page with nothing to write gets no write, no audit row and no new Last Modified; "N pages were updated" counts only pages written. Nothing written and nothing left alone: "No change detected."
- The answer is the count, then the left-alone sentences, then the refusals ("Access denied for …", "could not be saved"); a left-alone sentence makes it `partial` (`pg_explorer_bulk_pages_status()`).
- Before, every allowed page was counted, audited and stamped, and a refusal replaced the count in the toast (`tests/explorer_handle_bulk_edit_test.php`).
- It writes styles to the page even while a theme is previewed, as the page screen does; only Modify Selected writes `preview_styles`.

Related: docs/memory/ui/page-bulk-edit.md, docs/memory/workflow/bug-hunt-areas-page-bulk-edit.md
