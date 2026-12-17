---
name: data-binding-hunt
description: The bug hunt in the designer's data binding (2026-12-17): the script-scheme gaps in list rows and finished values, the Turkish A to Z list order, what read clean
---

## Which area was it?
- Bindings of text, picture, link and visibility to a field (`_apply_bindings()`, `pg_binding_text_slot()`), the token fill (`pg_sw_apply_tokens()`), lists inside a record (`includes/fn/widgets_lists.php`), the page's record outside a widget (`includes/fn/page_facts.php`), references (`collections.php`), attribute tokens (`widgets_attrs.php`), the form list and form item view renderers. The comments widget was left out.

## What was fixed?
- A list row's value, or a record value standing in a row, printed into a link's href (or a form action, a picture's or player's src, a poster) as written: a visitor's `javascript:alert(1)` in a field listed by "Values of a field", or a record title bound to a link inside the row, became a live script link. The record template's fill refused it, the finish pass did not.
- `pg_sw_lists_guard_addresses()` gives such a token `#` before the row is filled; a picture keeps an inline image, the same value as text stays. Test: `test_widget_lists_row_address_refuses_script`.
- A value the renderer finished (`$extra` of `pg_sw_apply_tokens()`: `__filter_value`, the value a URL filter took from the page address, entity values) skipped the script-scheme check: a link bound to `__filter_value` printed `href="javascript:…"` from the address. The `$extra` branch runs the same check now. Test: `test_widget_href_scheme_finished_value`.
- A list's A to Z / Z to A order compared UTF-8 bytes, so Çilek, Şeftali, Özlem, Üzüm and Ğ… stood after Zeytin. `pg_sw_list_sort_key()` writes a Turkish letter as its base letter plus `~` (c, ç, d), İ/ı as i, another accented Latin letter as its base letter; natural order and the stable tie stay. Test: `test_widget_lists_order_turkish_letters`.

## What was read and found clean?
- `_apply_bindings()`: field names cut to `[a-z0-9_-]`, a format suffix cut to date characters and never on an href.
- Record fields in an address (`pg_sw_token_starts_address()` + `pg_sw_address_runs_script()`, control characters and entities decoded); rich text filtered, defused for PHP regions.
- The page's record outside a widget: placeholders filled escaped, an address only `http(s)://` or `/`; only allow-listed entity values and plain field kinds (no e-mail, file, rich text, office use).
- Attribute tokens refuse address, handler and SVG animation attributes and markup tokens.
- References read only complete records and no office-use fields of the other form.
- The form list: a failed record query (`false`) shows the empty state, as no records does; the record count, paging and limit run from the same filter clause.

## What is left?
- A designer typing spaces before a token in an href (`href=" ^^x^^"`) is not checked by either fill: browsers trim the space. Only the designer writes that.
- `{pg-rv:…}` / `{pg-ru:…}` placeholders are filled over the whole page after the widgets, so a visitor's text holding one prints the page record's public value there.
