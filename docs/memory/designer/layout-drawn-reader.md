---
name: layout-drawn-reader
description: Which layout a classic page draws (pg_layout_drawn(), pg_layout_drawn_pages()): the design style's layout type override, the own file, and the places that ask it (#13790)
module: layouts
---

## Which layout does a page draw?
- `pg_layout_drawn($page_type, $layout_type, $style_layout_type, $own_file)` (pure, `includes/fn/layouts.php`) answers as `render_layout()` draws: `'system'` (the type's system template), `'file'` (its own `data/layouts/<id>.php`), `'custom'` (the generated layout), `''` for a page type without a layout (`check_if_page_type_supports_layout()`).
- A non-empty style layout type (`style.layout_type`, `pg_render_layout_type()` at render time) wins over the page's `layout_type`. `$own_file` is `pg_layout_own_file()`: modified, file there, not hosted.
- `pg_layout_drawn_custom()`: `'file'` or `'custom'`, the pages that have a layout to edit.

## Where does the style override come from?
- `pg_layout_drawn_pages($page_ids, $style_layout_type = null)`: page id => `type`, `drawn`. A string is the override of the style drawing them all; `null` reads each page's own style (`page_style`, else its folder's, `get_style()`).
- The designer passes its design's (`pg_layout_style_override($style_id)` in `designer_screen.php`); the move's dry run the moved style's `layout_type`; the run and the earlier designs card the design's (a set's design has the set's majority written before the types step).
- The endpoint, the layout editor screen and the toolbar's Ctrl+G parameter pass `null`.

## Who asks it?
- `pg_layout_custom_page_ids()` (the layout code tab's pages, `_design.layoutPages`), `_pg_widget_type_facts()` (its `'modified'` is `drawn === 'file'`), hence `pg_classic_widget_offers()` and `pg_classic_type_facts()`, `pg_panel_layout_code()` (`layout_code`, refuses a page not drawing a custom layout before any sub action) and `edit_page_layout.php`.
- Also `generate_layout.php`'s Edit Layout button, the Edit Layout and Generate Layout links of Edit Page (`edit_page.php`) and the form's Fields screen (`view_fields.php`), and the field-change warning (`pg_field_form_layout_warning()`, `drawn === 'file'`) ([[page-layouts-hunt]]).
- The legacy run's `pg_ltd_type_target()` reads that `'modified'`, so a page whose file is not drawn is never a `file` target.

## What did it fix?
- #13790: a catalog page with an edited file and layout type set back to System was offered the file's convert ("the file would lose" list), and `layout_code` `convert_type` refused it ("This page does not use a custom layout."). Each place read a different part of `layout_type`, `layout_modified` and the style override.
- Architect (2026-12-06): a page whose own file is not drawn has no file offer and no dropped list and converts from the widget's starter, as the site draws it (`workflow/decisions-made-product-171.md`).
- A page with layout type System on a design whose override is Custom now gets the layout tab and the file convert; a Custom page under a System override loses them.

## Tests?
- `tests/layout_drawn_test.php`; `tests/designer_layout_code_test.php` (check order); `tests/classic_widget_convert_test.php`.
