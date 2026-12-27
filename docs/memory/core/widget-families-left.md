---
name: widget-families-left
description: The widget families still loaded by functions.php: files, functions, MB each frees, who calls them from outside, the functions to move to the helpers first
---

## Which families are left, and what does each free?
Measured 2026-12-26 at CI's path: the family's lines taken out of `functions.php`, a visitor's page read with `tools/load_peaks.php` (80.46 MB on PHP 7.1, 78.01 on 8.6, the comments, cart, checkout and account widgets still in; they have left since, `widget-comments-load.md`, `widget-cart-load.md`, `widget-account-load.md`). "Asked from" counts the files outside the family that call it or name it in a string, the core and other families included.

| Family | `fn/widgets_*` files | Functions | MB 7.1 | MB 8.6 | Asked from |
|---|---|---|---|---|---|
| catalog | catalog | 177 | 1.28 | 1.14 | 47 |
| starters | starters | 66 | 0.30 | 0.29 | 3, and 37 design template files |
| wishlist | wishlist | 16 | 0.08 | 0.07 | 8 |
| placement, gallery, row_fit | one each | 7, 6, 4 | 0.09 | 0.07 | 1, 2, 2 |

## Which function makes a family look asked for everywhere?
Files that ask it; moved to the helpers (or the core) first, the rest of the family has few callers.
- catalog: `_pg_inject_messages_node()` 23, `_pg_inject_html_after_messages()` 7, `_pg_find_system_widget_on_page()` 6.
- starters: the templates ask `pg_sw_order_event_lines()` (36 files) and `pg_sw_stock_note()` (33); what they ask about comments is in the core (`widgets_parts.php`), which loads that family itself.

## Who asks them outside a drawn page?
- catalog: about 20 files; the test names them once the family is out.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/functions-manifest-load.md
