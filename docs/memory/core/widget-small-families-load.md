---
name: widget-small-families-load
description: How the files of the small widget families (orders' and carts' lists, part forms, starters, record fields) are loaded since functions.php no longer names them, which stay and why, what it saved
module: widgets_starters, widgets_lists_order, widgets_parts_forms
---

## Who loads the small families' files?
- `pg_widget_load()` (`includes/fn/widget_load.php`): the caller names the family before the first line that names one of its functions, inside the function that needs it, as the other families (`widget-files-load.md`).

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md
