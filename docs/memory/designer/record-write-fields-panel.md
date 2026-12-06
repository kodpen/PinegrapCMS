---
name: record-write-fields-panel
description: The Preview's side panel "Fields not on this page" (RW3 of record-write-on-page): which fields it lists, each control kind, the sheet under 900 px, the placeholder of an empty frame
module: record_edit
---

## What is it?
- Board W3 lines 1 to 3 and 6 of `record-write-on-page-drawing.md`: while "Edit content here" is on, a panel 240 px wide at the right of the Preview, `#pg-re-side` in the Preview's document, drawn by the part `recordedit` (`style_designer_recordedit.js`, `side()`).
- Its section "Fields not on this page" lists every field of the record's read that no frame holds (`offPage()`: a field bound only as a picture's alternative text has a frame), in the form's order, each with its label and control. None left: "Every field of this record is on the page."

## Which control does each kind get? (kinds: `record-write-field-kinds.md`)
- `text`: a text box, a text area for a plain text area; `number`: a text box with the decimal keyboard; `date`: the browser's date field (`YYYY-MM-DD`); `address`: a text box without spelling or capitals.
- `rich`: an editable box with Bold, Italic and the two lists. `picture`: the thumbnail, "Choose a picture…" and "Remove the picture" (not for a required field).
- `choice` and a reference of one value: a list with "None" first. `check` and a reference of several (`separator` not empty): one box per option, a stored value the options lost kept and ticked.

## How is a change counted and saved?
- A panel input calls the same `change()` as a frame: the foot bar counts it, a refusal in place shows red under the control (`sideMark()`), `record_edit_save` sends it with the rest, and the changed-meanwhile check and its cards cover it (a choice's cards show option labels).
- Discard, a save, "Keep theirs" and a picture chosen draw the panel again; the focused control keeps the focus.

## What changes under 900 px?
- The panel is a sheet from the bottom (at most 70% of the height), opened by the foot bar's "Fields"; the foot bar stays while the switch is on so the button is there. Over 900 px the page gets `padding-right: 240px` (`html.pg-re-side-w`) and "Fields" is hidden.

## What does an empty frame show?
- A framed text with no value gets `pg-re-empty` and its placeholder "Write the <label in lower case>" (`placeholder()`, CSS `:empty:before`). An empty picture shows "Choose a picture…" over it at all times.
- Left for later: dropping a file on an empty picture ("…or drop one here" of the drawing) needs an upload path the designer's picture chooser does not offer; a widget that prints nothing for an empty field has no element to frame.

## Which test guards it?
- `tests/record_edit_test.php` (controls, separators, options, the option refusal, rows written as a list), `tests/record_edit_spots_test.php` (`address` taken by `text`), `tests/record_edit_preview_test.php` (`test_record_edit_preview_side_panel`).

Related: docs/memory/designer/record-edit-in-place-preview.md, docs/memory/designer/record-edit-in-place-server.md, docs/memory/designer/record-write-on-page-drawing.md
