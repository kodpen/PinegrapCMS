---
name: form-box-own-name
description: A Switch or Checkbox added to a designed form, or a copied field, takes a field name and an element id of its own when they are taken (#21569); which boxes go on sharing one name on purpose
module: custom_form
---

## When does an added box take a name of its own?
- When it was just added or copied and another field of the page's own form has its name. `_cfAdoptAdded(nodes, copied)` hands the added nodes to `_cfOwnNames()`, then `_cfEnsureNames()` runs as after any drop (PR #21608).
- Ways in: double-click and Enter on a palette row, a drag to the canvas or the Overview, the command palette, Paste, Ctrl+D, Duplicate in both context menus (`_sdDuplicateNodes()`), Alt+drag. A move asks nothing.
- The name comes from the label, as a second text box's does: `anahtar`, then `switch` in English, `anahtar_2` in Turkish.
- Before, a second Switch or Checkbox kept the palette's name: both were one field, and an answer did not say which was ticked. A duplicated text box shared its name until the next save.

## Which field keeps the name?
- The one that was there first, wherever the new one lands. Before, a field put above one of its name took the name, and the stored field lost its row (`_cf.ids`).
- A copy never carries the row id of a field still in the form, not even one renamed since the copy was taken.

## What else does a copied field get?
- An element id of its own, its label's `for` with it. Before, both labels named one control: a label written on the copy changed the original's too, and a click on it ticked the wrong box.
- Rules inside a copied field group follow the copied field they name.
- `_sdPasteShape()` leaves out a control's id and its label's `for`, so a second Paste still lands beside the renamed copy.

## Which boxes share a name on purpose?
- Boxes of one `fieldset`: a copied option, or a box dropped into a Checkbox group, joins the question under the name it has.
- A group grown from the Options panel: a copy beside it of one of its boxes is one more answer. Such a group is two boxes or more with values of their own; two Switch items (both `evet`) are not one.
- A copied radio button: one more answer. A copy of a whole group is one question with its own name.

## What about a form stored with shared names?
- Opening and saving it renames nothing, nor does adding another field (tried 2026-12-26). A copy of one of the two is a field of its own.

## What is stored for a ticked box?
- The box's `value`, `evet` from the palette, not its label. The answers, the CSV export and the notification mail each hold one entry a box, empty for one not ticked (tried 2026-12-26).

## What was left?
- Two Switch items in one `fieldset` that is a section of several fields still become one question: a `fieldset` is a group (`designer-form-palette-and-fields.md`).
- The Assistant's changes do not reach inside a form widget; a form it makes names its fields itself (`pg_design_ai_site_*`), read, not tried.

Tests: `tests/designer_form_box_own_name_test.php`.

Related: docs/memory/designer/form-field-added-after-field.md, docs/memory/designer/custom-form-sync.md
