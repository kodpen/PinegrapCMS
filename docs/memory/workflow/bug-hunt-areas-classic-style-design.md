---
name: bug-hunt-areas-classic-style-design
description: The bug hunt of a classic style opened in the visual designer (classic_style_design.php and its callers, #13900): the three faults fixed and what read clean
module: classic_style_design
---

## Which area did the hunt read?
- 2026-12-06 (#13900): `includes/fn/classic_style_design.php`, its callers `edit_system_style.php` (`?classic=1`), the converting save in `includes/designer_screen.php`, the bulk move's `pg_ltd_run_design()`, with `tests/classic_style_design_test.php`.

## What was fixed?
- A classic style listed on the designer home (a page of it has a tree) opens without `?classic=1`; its Save posted the row's framework key, Bootstrap 5, and `pg_classic_style_mark_design()` wrote it. The pages still drawing `style_code` lost the activated theme and got Bootstrap 5. The converting save now always writes `legacy`.
- A classic style's Head code, never printed (`get_page_content.php` prints `style_head` only for `system` styles), went live on every page once the row became a design: the editor showed it in the Head code field and saved it, the bulk move kept it. The field starts empty for a `custom` row and `pg_classic_style_design_columns()` clears it on a row still `custom`.
- Before the update that adds `page.page_tree_json`, the open went ahead and the save wrote the first tab's code over `style_code`. The open is refused until then.

## What read clean?
- The frame split and its page trees, the component found again or brought back (`_pg_tpl_row_in_use()`), the `<cregion>` lookup, managed files, folder styles against `get_style()`, the folder pages and their conversion (the UPDATE's own condition, the session's form messages kept), the role gates on open and save.

## What is left?
- A classic style opened from the designer home is converted by Save without its frame: its pages with no tree keep drawing `style_code`, and the "Also convert" box is not offered.

Related: docs/memory/designer/classic-style-design-save.md, docs/memory/designer/classic-style-to-design.md
