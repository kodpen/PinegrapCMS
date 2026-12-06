---
name: canvas-data-label-sort
description: How a canvas data layer sorted by its label orders number and word labels (both twins, the shared fixture's label_sort), and the row-order fault it fixed (#13710)
---

## How does a data layer sort by its label?
- With Sort set to the label: labels that are numbers come first in numeric order (`-1.5`, `3`, `10`), then every other label as words without case (`2XL`, `L`, `M`, `xl`). Descending is the same list reversed; labels that compare equal keep the order they first come in the table.
- A label is a number by `dataNumber()` / `pg_image_draw_data_number()`: a number cell, or text that is only an optional minus and digits with one dot. `2XL`, `1,5` and `10 kg` are words.

## Where is the rule?
- `dataCompare()` in `assets/js/pg_image_editor_model.js` (DATA section) and its twin `pg_image_draw_data_compare()` in `includes/fn/image_draw_data.php`. Change both together.
- The shared fixture `tests/fixtures/canvas_data/layers.json` holds `label_sort`: one label set in several row orders with the sorted `asc` and `desc`. `tests/image_editor_data_test.php` (the model under Node) and `tests/image_draw_data_test.php` (the server) both lay it out.

## What did it fix?
- #13710: the rule compared two labels as numbers when both were, else as words. With `3`, `10` and `2XL` that is not transitive (3 < 10, "10" < "2XL", "2XL" < "3"), so the sorted order followed the table's row order and the server's draw could differ from the browser's. A number now never meets a word as words, so the order is one whatever the rows.
