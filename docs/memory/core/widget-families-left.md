---
name: widget-families-left
description: The widget families still loaded by functions.php: files, functions, MB each frees, who calls them from outside, the functions to move to the helpers first
---

## Which families are left, and what does each free?
Measured 2026-12-26 at CI's path: the family's lines taken out of `functions.php`, a visitor's page read with `tools/load_peaks.php` (80.46 MB on PHP 7.1, 78.01 on 8.6, the comments, cart, checkout, account, catalog and Favourites widgets still in; they have left since, `widget-comments-load.md`, `widget-cart-load.md`, `widget-account-load.md`, `widget-catalog-load.md`). "Asked from" counts the files outside the family that call it or name it in a string, the core and other families included.

| Family | `fn/widgets_*` files | Functions | MB 7.1 | MB 8.6 | Asked from |
|---|---|---|---|---|---|
| starters | starters | 66 | 0.30 | 0.29 | 3, and 37 design template files |
| placement, gallery, row_fit | one each | 7, 6, 4 | 0.09 | 0.07 | 1, 2, 2 |

## Which function makes a family look asked for everywhere?
Files that ask it; moved to the helpers (or the core) first, the rest of the family has few callers.
- starters: the templates ask `pg_sw_order_event_lines()` (36 files) and `pg_sw_stock_note()` (33); what they ask about comments is in the core (`widgets_parts.php`), which loads that family itself.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/functions-manifest-load.md
