---
name: classic-style-design-save
description: Save of a classic style opened in the visual designer: what the converting save writes, the legacy framework, the Head code cleared, the refusal before the database update (#13900)
module: classic_style_design
---

## What happens before and at Save?
- Opening writes only the component row. The pages arrive with `converted: 1`, so their tabs start unsaved (baseline null in `_pgTabsInit()`); the editor opens with framework `legacy` and the style's head assets in the asset panel.
- Save (`pg_designer_screen_post()`): `$converting` when the stored row is not `visual_designer`; a content-level save is refused. `save_system_style()` sets `style_type = 'system'`, `style_layout = 'visual_designer'`; then `pg_classic_style_mark_design()` (also the bulk move's) sets `style_framework` to `legacy`, never the posted key (#13900): an open without `?classic=1` posted Bootstrap 5, its pages lost the activated theme and got Bootstrap 5.
- An open without `?classic=1` no longer reaches the save: the editor sends it to the dry run, and a converting save without the `classic=1` open of the style in the session is refused (`classic-style-editor-door.md`).
- Head code: `get_page_content.php` prints `style_head` only for a `system` style, so a classic one never printed it. The editor opens a `custom` row with the Head code field empty, and `pg_classic_style_design_columns()` clears it when the row is still `custom` (the bulk move); the editor's own save comes as `system` and keeps what was typed (#13900).
- Before `pg_multi_page_design_ready()` the open is refused (`pg_classic_style_refusal($row, false)`): the save would write the first tab's code over `style_code` (#13900).
- `style_code` stays: the fallback of a page with no tree. `layout_type`, `collection`, `theme_id` stay; pages keep `page_type`, `layout_type`, `layout_modified`.

## Tests?
- `tests/classic_style_design_test.php`: the refusal, the design columns, the converting save's `legacy` key and the empty Head code field (read from the source).
