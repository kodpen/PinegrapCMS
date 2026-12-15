---
name: designer-preview-stored-widget-for-content-roles
description: What the Preview endpoints (preview_widgets, preview_records, preview_record_open, widget_ghosts) take from a widget row by the caller's level; content roles draw the stored widget
module: designer
---

## What does the Preview take from a request's widget row?
- `pg_designer_preview_request_widget($widget, $full)` narrows each row by `pg_designer_is_full($user)`. A full designer's row is used as sent: the tree and settings the editor holds, saved or not.
- Anyone else (Manager, User in the editor) keeps only `id`, `case` and `record`. `pg_designer_preview_override_rows()` reads the missing `tree_json` as '' and `cfg` as null, and the render falls back to the stored `shared_components` row.

## Which endpoints narrow the rows?
- `preview_widgets`, `preview_records`, `preview_record_open` and `widget_ghosts` in `includes/panel/designer.php`, the Preview endpoints on the content-role allow-list.
- The SEO check and Compare go through `pg_seo_check_draft_render()`, which takes overrides from full designers only (`includes/fn/seo_draft.php`).

## What does widget_ghosts draw for a row without a tree?
- `pg_designer_widget_ghosts()` reads the stored `tree_json` of the widget when the row carries none, as it already read the stored settings. A content role sees the stored widget's ghost records; a widget changed in an unsaved tab shows its saved look until a designer saves it.

## Why?
- A content role cannot change a shared widget (`designer-content-roles-save-gate.md`), so its Preview draws what is saved, the same rule as the SEO draft render. Tests: `tests/designer_preview_stored_widget_test.php`.
