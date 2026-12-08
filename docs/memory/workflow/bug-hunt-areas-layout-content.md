---
name: bug-hunt-areas-layout-content
description: Bug hunt of generated layout content (generate_layout_content.php, generate_layout.php, 2026-12-08): same-name fields, a type change's old fields, Edit Layout under a style override
---

## Which area was hunted?
- `generate_layout_content.php` (`generate_layout_content()`, `replace_render()`, `generate_form_layout_content()`), the Generate Layout screen `generate_layout.php` with its template, and `pg_layout_strip_template_header()` / `pg_layout_generated()` / `pg_layout_read()` / `pg_layout_save()` in `includes/fn/layouts.php` as they call it.
- The text matters twice: the stock custom layout of a custom form, billing, shipping or express order page evaluates `generate_form_layout_content()` on every request, and the layout code tab and the layout editor compare a saved layout with `generate_layout_content()`.

## What was fixed?
- Two fields with the same name (an older form can hold them; the field screens refuse only a new one) were read keyed by name: the first field's place drew the second and the first was gone from the visitor's form, though still validated. The rows are a list now.
- The fields were pinned to their form type only on an Express Order page. A custom form page turned Billing Information or Shipping Address & Arrival kept its custom rows (on purpose, `commerce/checkout-form-fields-form-type.md`) and the layout wrote them as inputs with no label that the checkout never saves, with undefined index warnings. It takes `pg_field_form_page_type_filter()` like the other readers.
- Generate Layout's Edit Layout and the Summary's Layout Type read the page's own `layout_type`. Under a style whose layout type overrides it, a Custom page linked to the layout editor, which refused it, and a System page drawing a custom layout had no link. They ask `pg_layout_drawn_pages()` as the editor does (`ui/generate-layout-screen.md`).
- Tests: `tests/generate_form_layout_content_test.php` (a stubbed database in a fresh PHP), `tests/generate_layout_screen_test.php`.

## What was read clean?
- The template search strings of the four form page types match their templates; a type without a template returns ''; the header strip; `replace_render()` for the cart and express order's product form; option values and labels escaped with `h()`.
- Field names cannot carry `<`, `>` or `/` on any write path (add, edit, quick edit, the designer's form manager), so the `<!-- name -->` comment cannot open PHP in the evaluated text.
- The screen's 404s, its area check (Designer), its escaping of the page name, breadcrumb and Summary; it writes nothing, so it has no token.

## What was left?
- Nothing found outside the area.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/generate-layout-screen.md, docs/memory/designer/layout-drawn-reader.md, docs/memory/commerce/checkout-form-fields-form-type.md
