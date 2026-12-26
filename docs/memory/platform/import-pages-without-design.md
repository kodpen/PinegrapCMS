---
name: import-pages-without-design
description: Import from another platform: pages the import will refuse (no design on the site, or a manager's import) are counted as "Will be skipped" in the check and the reason is named
module: importers
---

## Which pages does the import refuse?
- All of them, when the site has no design made in the designer (no style with `style_layout = 'visual_designer'`), and when the person who uploaded the file is neither a designer nor an administrator.

## What does the check say of them?
- They stand under "Will be skipped", not "New", and a line under the table says that the file's pages will be skipped and why; the first items carry the reason in their Note (#21216). Before, the check promised them as new and the run failed each one.
- `pg_import_precheck_page()` asks `pg_import_page_refusal()` (`includes/import/write_page.php`), the same function the writer asks before it writes a page, so the two cannot differ. `pg_import_precheck()` hands the check the import's row as its second argument.
- The folder is chosen after the check; it plays no part, since a page falls back to any design of the site.

Related: docs/memory/platform/import-screen.md
