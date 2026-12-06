---
name: bug-hunt-areas-page-custom-layout
description: Bug hunt of a page's custom layout (2026-12-05): includes/fn/layouts.php and render_layout(), generated while unmodified, edit and reset; what was fixed and what read clean
module: layouts
---

## Which area was it?
- "Page custom layout": `includes/fn/layouts.php` and `render_layout()` (`includes/fn/content.php`) for a page with layout type `custom`: generated from the page type's template while unmodified, saved to `data/layouts/<id>.php` once edited, reset by saving the generated text (`designer/layout-code-tab.md`).
- PR #13788.

## What was fixed?
- A page marked modified whose `data/layouts/<id>.php` is missing (Migration screen, restored database, deleted file) drew an empty system region with a PHP warning, and the layout tab showed an empty text: both now take the generated layout (`pg_layout_own_file()`).
- Changing a page's type kept `layout_modified`, so the layout edited for the old type (a custom form's) was included for the new one: wrong markup and PHP warnings. The page screen and the Pages list's quick type edit now mark it unmodified (`pg_layout_type_change_sql()`).

## What became an issue?
- #13790: "Convert to design elements" offers a file-based convert for a page whose edited layout is not drawn (layout type System) and the `layout_code` endpoint refuses it; the offers, the endpoint, the layout tab and the legacy run read the design style's layout type override differently. Needs a decision.

## What read clean?
- `pg_layout_file_name()` (no path from a request), the white-space blind comparison, `pg_layout_save()` (failed write refused, page cache dirty on save), the template header strip on every page type template, `replace_render()`.
- `generate_form_layout_content()` (field names and option values cannot carry PHP into the eval'd text: `<`/`>` are refused or escaped), the endpoint's role and token order, `edit_page_layout.php` and the designer tab's read, Regenerate and save, page delete and duplicate.
