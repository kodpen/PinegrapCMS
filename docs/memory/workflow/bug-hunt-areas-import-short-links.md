---
name: bug-hunt-areas-import-short-links
description: The bug hunt of Import Short Links (2026-12-06): the CSV import screen and pg_short_link_import(), what was fixed, read clean and left open
---

## Which area was hunted?
- Import Short Links (`import_short_links.php`) and `pg_short_link_import()` in `includes/fn/short_link_redirects.php` with the CSV reader it calls. Earlier: `bug-hunt-areas-short-links.md` (#12919).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/short-link-csv.md
