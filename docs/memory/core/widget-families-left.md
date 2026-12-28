---
name: widget-families-left
description: The widget and comment files that stay in functions.php though a page may not need them: what each would free, how many places name it, why it stays
---

## Which files stay in every load, and what would each free?
Measured 2026-12-27 at CI's path: the file's line taken out of `functions.php`, a visitor's page read as `tools/load_peaks.php` does (75.10 MB on PHP 7.1, 70.55 on 8.6). "Places" are the functions outside the file `tests/functions_manifest_load_test.php` then names.

| File | MB 7.1 | MB 8.6 | Places |
|---|---|---|---|
| `comments.php` | 0.42 | 0.46 | 119 |
| `comment_likes.php`, `comment_own.php`, `comment_announce.php` | | 0.05, 0.04, 0.04 | |
| `widgets_entity_fields.php` | 0.15 | 0.13 | 21 |
| `widgets_lists_product.php` | | 0.08 | |
| `widgets_lists_tree.php`, `widgets_lists_calendar.php` | | 0.04 each | |
| `widgets_placement.php` | 0.04 | 0.03 | 2 |
| `widgets_lists_menu.php`, `widgets_lists_paging.php`, `widgets_lists_data.php` | | 0.03, 0.01, 0.01 | |
| `widgets_row_fit.php` | 0.01 | 0.01 | 2 |

## Why do they stay?
- `comments.php` is asked by the panel, the jobs, the Workspace, the migrations and the privacy tools: 119 places that each need a load, for less than half a megabyte.
- `widgets_placement.php` is named where every widget is drawn, and the lists of product, menu, tree and calendar by `pg_sw_list_sources()`: a page with a widget would bring them back.
- The core (architect, 2026-12-28): it stays. Loaded only by a page that holds a widget it gains such a page nothing, and nearly every visitor's page holds one; a page without one, a panel screen and a job would read about 3.8 MB less on PHP 7.1 (`widget-files-load.md`), against about 70 places that ask `function_exists()` for a core function and would each need a load. Asked again only when a load stands at its ceiling and no other cut is left.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-small-families-load.md, docs/memory/core/functions-manifest-load.md
