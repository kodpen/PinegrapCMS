---
name: widget-catalog-load
description: How the catalog and Favourites widgets' files are loaded since functions.php no longer names them: who calls pg_widget_load(), where the functions others ask went, what it saved
module: widgets_catalog, widgets_wishlist
---

## Who loads the catalog widgets' files?
- `pg_widget_load()` (`includes/fn/widget_load.php`), two families of one file each: `catalog` (the catalog list, the product detail, their feeds and structured data) and `wishlist` (Favourites). The caller names the family before the first line that names one of its functions, inside the function that needs it.

## Where did the functions many files ask go?
- `widget_helpers.php`: the two that put a widget's messages in its tree, the search for a page's catalog widget, a product's title, description and price block.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md
