---
name: data-binding-hunt
description: The bug hunt in the designer's data binding (2026-12-17): address checks in list rows and finished values, the Turkish A to Z list order, what read clean
---

## Which area was it?
- Bindings of text, picture, link and visibility to a field (`_apply_bindings()`, `pg_binding_text_slot()`), the token fill (`pg_sw_apply_tokens()`), lists inside a record (`includes/fn/widgets_lists.php`), the page's record outside a widget (`includes/fn/page_facts.php`), references (`collections.php`), attribute tokens (`widgets_attrs.php`), the form list and form item view renderers. The comments widget was left out.

## What was fixed?
- A list row's values, and record values standing in a row, filled a link's, form's or media element's address without the scheme check the record template applies (`pg_sw_address_runs_script()`). `pg_sw_lists_guard_addresses()` gives such a token `#` before the row is filled; a picture keeps an inline image, the value as text stays. Test: `test_widget_lists_row_address_refuses_script`.
- The `$extra` values of `pg_sw_apply_tokens()` (finished by the renderer, among them `__filter_value` from the page address) skipped the same check; they go through it now. Test: `test_widget_href_scheme_finished_value`.
- A list's A to Z / Z to A order compared UTF-8 bytes, so Çilek, Şeftali, Özlem, Üzüm and Ğ… stood after Zeytin. `pg_sw_list_sort_key()` writes a Turkish letter as its base letter plus `~` (c, ç, d), İ/ı as i, another accented Latin letter as its base letter; natural order and the stable tie stay. Test: `test_widget_lists_order_turkish_letters`.

## What was read and found clean?
- `_apply_bindings()`: field names cut to `[a-z0-9_-]`, a format suffix cut to date characters and never on an href.
- Record fields in an address (`pg_sw_token_starts_address()` + `pg_sw_address_runs_script()`, control characters and entities decoded); rich text filtered, defused for PHP regions.
- The page's record outside a widget: placeholders filled escaped, an address only `http(s)://` or `/`; only allow-listed entity values and plain field kinds (no e-mail, file, rich text, office use).
- Attribute tokens refuse address, handler and SVG animation attributes and markup tokens.
- References read only complete records and no office-use fields of the other form.
- The form list: a failed record query (`false`) shows the empty state, as no records does; the record count, paging and limit run from the same filter clause.

## What is left?
- The address check reads a token only right after the attribute's quote; text a designer writes before it is not read.
- `{pg-rv:…}` / `{pg-ru:…}` placeholders are filled over the whole page after the widgets (public record values only).
