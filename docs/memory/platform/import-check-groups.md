---
name: import-check-groups
description: Content import: the check's groups New, Already here and Cannot be placed, the reasons with names, and the one function per kind that the check and the run both ask
module: importers
---

## How does the check know what the run will not write?
- Each writer has one function that says why an item is not written, `pg_import_precheck_<kind>($item, $import)`; the check and the writer both ask it, so the two cannot drift apart.
