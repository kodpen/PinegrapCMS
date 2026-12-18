---
name: page-layouts-hunt
description: The bug hunt in page layouts (2026-12-18): layout links and the field-change warning on the page's own layout type, a duplicated form page's layout naming the original's fields; what was read clean
module: layouts
---

## Which area was it?
- `page-layouts` of a hunt round (`workflow/bug-hunt.md`): `edit_page_layout.php`, `generate_layout.php`, `generate_layout_content.php`, `includes/fn/layouts.php`, the `layout_code` action (`pg_panel_layout_code()`) and the places linking to them.

## What was fixed?
- Edit Page and the form's Fields screen showed Edit Layout and Generate Layout from the page's own `layout_type`. Under a style whose layout type says System, Edit Layout opened a 404 ("This page does not use a custom layout."); under a style saying Custom a System page had no link. Both now ask `pg_layout_drawn_pages()` as the editor does ([[layout-drawn-reader]]).
- The field-change warning ("You might need to edit the custom layout now…") read `layout_type = 'custom'` and `layout_modified`: missing for a page under a Custom override, shown for a page whose file is not drawn. It now warns when the page draws its own file (`drawn === 'file'`).
- Duplicate of a form page (custom form, billing information, shipping address and arrival, express order) copied its layout file as it stood, but the copy's fields get new ids: the copy's form drew no labels and posted the original's ids, so its answers were lost.
- `duplicate_page()` now moves the ids with `pg_layout_field_id_map()` (by name, case aside, within one form type) and `pg_layout_remap_field_ids()` (`$field[...]`, `$shipping_field[...]`, `field_<id>`, and a custom form's bare `name`/`id`/`for`), one pass each.

## What was read and found clean?
- Field names cannot put code into the generated layout, which `custom_form.php` evals: both save paths strip `<` and `>` (`pg_field_form_name_has_reserved_chars()`, `pg_cf_clean_field_name()`).
- Every field type `pg_cf_field_types()` lists has markup in `generate_form_layout_content()`; its helpers are loaded by `functions.php`. `replace_render()` matches only the two `product_form.php` calls.
- The editor's role (0-1), token and drawn-layout gates, the file path from an integer id only, save's failed-write refusal, the shell's escaping of title and breadcrumb, a deleted page style (no override at render or in the reader alike).

## What is left?
- `pg_cf_copy_page_fields()` keys the copy's fields by name only, so an express order page's billing field named as a shipping field is not copied; its layout id is then left as it was (issue #16276).

## Tests?
- `tests/layout_page_links_test.php`.

Related: docs/memory/designer/layout-editor-classic.md, docs/memory/designer/layout-own-file.md
