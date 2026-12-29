---
name: page-clicks-layer-record
description: The record choice of the designer's Clicks layer: which records it lists and in what order, the 30 or 7 days, the address ?clicks=form.55, what a record without clicks says, the figures measured
module: page_clicks, page_trouble
---

## When is a record offered?
- The panel's first row is "Record" with "All records" chosen, on a page some record was counted on in the last 30 days or when the layer is opened on a record; other pages keep the panel without the row. Beside the device stands "30 days / 7 days" (`ui/visitors-modern-drawing/record.html`, its part on the designer).
- "All records" is the page's own rows, never a sum of the records'.

## Which records are listed?
- Those counted on this page in the last 30 days, most viewed first, of the kinds `form`, `product` and, with commerce on, `product_group`: `designer/page_clicks_records` `{page_id, q?}`, asked only when the menu opens.
- Judged by `pg_content_named()` before the cut, for every role: a deleted record, one not complete or one the person is not told by name has no row and is not counted. Product groups are not judged by it; one in the bin has no row.
- The search is the server's, by the title, the reference code or the product's name. 20 rows; the foot says more are there.

## How is the layer opened on a record?
- `edit_style.php?…&clicks=form.55` (`type.id`, as in the signed tag); `clicks=1` opens it for all records. The parameter leaves the address once read. `?record=` is another one: it opens the record in the Preview.
- A record that is unknown, gone or not told to the person: the figures of all records, with one line saying so. The answer does not tell which of the three it was.
