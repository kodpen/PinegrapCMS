---
name: widget-files-load
description: How the files of a site's widgets are loaded once functions.php no longer names them: the loader by family, the doors that call it, the helpers that stay in the general load
---

## Who loads a widget's files?
- `pg_widget_load('<family>')` in `includes/fn/widget_load.php`: one list says which files a family has. The door that draws, saves or reads a widget names the family, never the files.
- A family that has not left `functions.php` yet is loaded there; the list names only the families that left.

Related: docs/memory/core/functions-manifest-load.md, docs/memory/core/picture-files-load.md, docs/memory/platform/request-memory-limit.md
