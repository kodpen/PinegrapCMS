---
name: widget-loop-tail-table-row
description: A block added at the end of a widget's loop (form answers, gift card, payment schedule) stands in a table row of its own when the loop repeats table rows (#21994)
module: widgets_parts
---

## Where does the tail stand when the loop repeats table rows?
- In a `tr.pg-hide-if-empty` of its own with one cell over all columns, directly under its product (`pg_sw_loop_blocks_in_rows()`, editor `_sdLoopBlocksInRows()`); the block's conditions move to that row, so a plain product draws no empty row. The receipt e-mail of every design template is such a table.
- Symptom (#21994): the `div` stood in the `tbody`, and browsers and mail clients moved every answer above the table. A layout saved with the block beside the rows is mended when drawn and when opened in the editor.
- The cart's three blocks and the related products go the same way. Left alone: a block in a cell the design chose, a list that repeats `tr` itself, a part drawn elsewhere on the page (between its fences).
- Tests: `test_widget_parts_item_blocks_stand_in_table_rows` and the editor twin in `tests/widget_default_parts_item_test.php`.

Related: [[widget-default-parts-order-items]], [[widget-default-parts]], [[widget-parts-hunt]]
