---
name: form-field-added-after-field
description: A Form palette item added by double-click lands after the selected field, never inside it (#21510); which box counts as one field, what still takes it inside, whose legend names a check box
module: custom_form
---

## Where does a double-clicked form field land when a field is selected?
- After the field's block, side by side with it, whatever part of the field is selected: `_sdInsertSpot()` asks `_cfTakesAdded()` for every `cf_field` payload, on the way in and on the way up (PR #21524).
- The same for Enter or Space on a palette row, the Recently used and Favourites rows: they run the same double-click.
- Before, each new field went last inside the block of the one before: twenty fields stood twenty levels deep, a Switch after a Ranking was stored as "Ranking", a check box after a Checkbox group became one of its answers, and a "Show this group if" rule on the first block hid all the rest.

## Which box is one field?
- `_cfIsFieldBox()`: a box whose own child is its one control, or whose own label names one control in it; a `fieldset` whose first control is a group of boxes, a table question or a ranking. Fields an older form nested in the box do not change the answer.

## What still takes it inside?
- A Field group, a section or `fieldset` holding several fields, a column, and a block still without its control. A hidden field does not make its box a field.
- A Label goes into the selected field: it belongs to one.

## What about a Step and the CAPTCHA?
- A selected Step gets the field right after its break, as the first of that step. Inside the break itself the site draws nothing: `pg_cf_step_groups()` and `_pg_cf_controls()` skip a break's contents once anything follows it (confirmed 1, 2026-12-26).
- After the CAPTCHA's box, which goes with its contents when the CAPTCHA is off.

## What does not go through it?
- A drag: a field dropped into another by hand stays there.
- Paste (`_sdPasteSpot()`): into the selection when it holds children, beside it when it is a copy of it.
- The Assistant's changes name their own place; the command palette (Ctrl+Shift+P) lists no Form items.

## Whose legend names a check box?
- The legend names the first question of its `fieldset`. A lone check box or radio standing there as another field goes by its own label (`_cfControls()` `guest`, `_pg_cf_legend_names()` on the server); a group of two boxes or more keeps the legend.
- A form built with nested fields is not moved. Its stored label is mended by the next save that writes the page; pressing Save with nothing changed skips the page and leaves it (tried 2026-12-26).
- A Switch nested in a Checkbox group shares the group's name: it stays one of its answers until it is moved out by hand.

## What was left?
- Two Switch (or two Checkbox) items in one form share a name outside a `fieldset` and are stored as one field, dragged or double-clicked (`custom-form-sync.md`). A field name written in the Form Field panel goes to both.

Tests: `tests/designer_form_field_after_field_test.php`.

Related: docs/memory/designer/palette-insert-at-selection.md, docs/memory/designer/custom-form-sync.md
