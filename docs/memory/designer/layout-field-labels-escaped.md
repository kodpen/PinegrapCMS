---
name: layout-field-labels-escaped
description: A field's label in page layouts (View Order, custom form, generated rows, starter layouts) goes through h(); how the layout converter reads both ways, what an older site layout does
module: layout_convert
---

## How does a page layout print a field's label?
- Through `h()`: `<?=h($field['label'])?>` in a loop (`includes/templates/view_order.php`), `<?=h($field['<id>']['label'])?>` in the rows `generate_form_layout_content()` writes (`$shipping_field` for an Express Order's shipping form) and in the starter site's custom form layouts (#18008). Before, a label like `Ali's "Çay" <Şişli>` was read as markup.
- A label is plain text by decision (`core/output-escaping.md`), so markup typed into one shows as typed. An information field's `information` is rich text and stays raw.

## What about a layout file a site already has?
- It keeps its raw label until the layout is generated again; nothing rewrites it. A page on the stock layout generates its rows on each request and is right at once.

## How does the layout converter read it?
- `_pg_lfc_echo()` takes the label with and without `h()` and gives it escaped in both cases, so an older layout converts to the same elements. A row the layout left out (`_pg_lfc_missing_html()`) is escaped too.
- Words beside an element (`Name <span>*</span>`) become a content node, whose text is markup: `node-text-and-whitespace.md`.

## Which raw prints in these files are right?
- `data_info` (escaped or filtered where it is made), prices, dates, a product's `full_description`, order receipt messages and an arrival date's `description` (the operator's HTML, `api/api-store-arrival-dates.md`).

## Tested?
- `tests/layout_label_escaping_test.php` (template, generated rows, starter layouts), `tests/layout_form_convert_test.php` (`test_layout_form_convert_label_is_text`).
