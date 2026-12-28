---
name: erp-price-box
description: The box of an ERP price with up to four decimals: written out as read when it is left, a line under 1.085 that can be meant two ways, and the shared functions another screen calls
---

## What happens when the box is left?
- The figure is written out as it was read, grouped and with two decimals at least: 1.085 becomes 1.085,00 where a comma is the decimal mark, 1,085 becomes 1,085.00 where a point is. The line's total follows at once. What is refused (a letter, a fifth decimal) and an empty box stay as typed.
- One shape gets a line under the box: the site's grouping mark once, one to three digits before it that do not begin with 0, three behind it. "Read as 1.085,00. For the smaller price write 1,085." It stops no save, is read out (`role="status"`) and goes when the figure changes.

## Why is such a figure not refused?
- Architect (2026-12-26): nothing is refused for that shape, "1.085" is how a person in Turkey writes one thousand and eighty-five. The reading stays the one of `commerce/typed-price-one-reading.md`, and the box says what it read. Before, a slip was saved a thousand times too large without a word.

## How does another screen take it?
- `includes/erp/price_box.php`, required by the screen that has such a box (not in the general load): `erp_price_box_attributes()` on the input, `erp_price_box_text($price)` to fill it, `erp_price_box_scripts()` once a page. The server reads the box with `erp_price_typed()`; `erp_price_box_told($typed)` is the line, or '', for a cell the server answers.
- `assets/js/pg_price_box.js` listens on the document for every `input[data-pg-price-box]`, rows added later included, before the screen's own listeners. `window.pgPriceBox`: `read()`, `text()`, `leave(input, marks)` (writes out and tells; `marks`, the attribute's value, for a box another script draws without it), `settle()` (takes the line away after a script changed the box).
- `erp_invoice_editor.js` needs it: a page that loads the editor prints `erp_price_box_scripts()` before it, the delivery note too.
- In a frame with the currency's code (`.form-adorn`) the line stands under the frame.
- Used by the lines of invoices, quotes and purchase documents, by Opening costs, and by the Account price column of the Account prices screen. A list column that changes in place gets it with `'price_box' => erp_price_box_marks_told()` in its definition: `pg_list_table_edit.js` then calls `leave()` before it compares and sends.

Tests: `tests/erp_price_box_test.php` walks one list of figures through both sides and both marks.

Related: docs/memory/erp/erp-fine-unit-price-lines.md, docs/memory/erp/erp-fine-unit-price-model.md, docs/memory/commerce/typed-price-one-reading.md
