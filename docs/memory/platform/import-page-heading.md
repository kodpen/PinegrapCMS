---
name: import-page-heading
description: Content import: a page whose text has no h1 gets its name as the first heading (write_page.php); what counts as an h1, entities in a name, the design's header, an empty body
module: importers
---

## Why does an imported page start with its name?
- WordPress and the others keep a page's name apart from its text and let their theme print it. The imported page had the name only in the browser's tab and no heading at all.
- `pg_import_page_body()` (`includes/import/write_page.php`) puts the name first as an `h1` when the text has none. It is the one writer of pages, so every source gets it, once.

Related: docs/memory/platform/import-pages-without-design.md
