---
name: import-pages-without-design
description: Import from another platform: pages the import will refuse (no design on the site, or a manager's import) are counted as "Cannot be placed" in the check and the reason is named
module: importers
---

## Which pages does the import refuse?
- All of them, when the site has no design made in the designer (no style with `style_layout = 'visual_designer'`), and when the person who uploaded the file is neither a designer nor an administrator.

## What does the check say of them?
- They stand under "Cannot be placed", not "New", and the card of that name gives the reason with the page names (`import-check-groups.md`); the first items carry the reason in their Note (#21216). Before, the check promised them as new and the run counted each as failed.
- `pg_import_precheck_page()` asks `pg_import_page_refusal()` (`includes/import/write_page.php`), the same function the page writer asks, so the two cannot differ. `pg_import_precheck()` hands the check the import's row as its second argument.
- The folder is chosen after the check; it plays no part, since a page falls back to any design of the site.

## Do the check's numbers and the report's agree?
- The run asks the same function before the writer (`pg_import_write()`) and skips the item with that reason, so the check's and the report's numbers agree (#21216). The report's columns are Made, Already here (`seen` in the counts), Skipped, Failed, in the wide column (they do not fit the status column); a run counted before `seen` keeps Made, Skipped, Failed.

Related: docs/memory/platform/import-screen.md
