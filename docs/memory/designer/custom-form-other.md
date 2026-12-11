---
name: custom-form-other
description: The "Other" option of a designed form field (rules.other, board N6): the markup's marks, the Options panel switch, the site's draw and check, the answer stored as "Other: text"
module: custom_form_kind
---

## What is it?
- A radio group, check boxes or a picture choice may end with an "Other" option whose text the visitor types. Drawing: board N6 of `form-new-fields-drawing.md`; built by FF6 (`custom-form-surveys.md`).
- Which kinds take it: `pg_cf_kind_takes_other()` (plain radio group, check boxes, `picture`); a rating, a scale, a table row and a ranking never do. Twin `_cfOtherTakes()`.
- Stored: `form_fields.rules.other = {"label": <the option's text>}` (`pg_cf_other_clean()`: plain, one line, at most 200 characters, "Other" when empty), kept by `pg_cf_rules_clean()`. No column.

## What is its markup?
- The last box of the group (`_cfOtherBlock()`, built from the first option so it looks like the others): `div.form-check.pg-other` holding the radio or check box with `data-pg-other` and value `pg-other` (`pg_cf_other_value()`), its label, and `input.form-control.pg-other-text[data-pg-other-text]` ("Please tell us", maxlength 200). In a picture choice: `div.pg-picture-opt.pg-other`, a tile with its text and no picture, spanning the row.
- The design save writes the rule from the markup: `_pg_cf_controls()` skips the text box (`pg_cf_other_is_text()`) and leaves the box out of the options, keeping its label text. `_cfIsFormControl()` skips the text box and `_cfFieldsOf()` gives the field `other`; `_sdCheckBlocks()` leaves the box out of the Options list (as `other`).
- The switch is the markup: there is no `_cf` flag; taking the box out of the canvas switches it off.

## Which panel rows does it have?
- Options panel: "Add “Other”" (a switch) for a group in a fieldset or a picture choice; on, a text box "Text of the “Other” option" renames it (empty is "Other"). New options are added before it; "Choose" (One, Several) of a picture choice turns it too.

## How does the site draw and check it?
- `pg_cf_other_draw()` (in `pg_cf_apply_field_bindings()`, before `pg_cf_picture_draw()`, which skips the box): the option sends `pg-other`, the text box is named `<field id>_other` with the text sent back; a check box loses `required`. A box whose field has no `rules.other` (page not saved since) is taken out.
- A failed send puts the error last in the "Other" box, after its text box (`pg_form_mark_invalid_controls()`, twin `place()`).
- `pg_cf_other_css()` (same text in `IFRAME_CSS`): the text box shows only while the option is chosen (a child selector: the canvas, wrapping every node, always shows it). `pg_cf_other_assets()` adds the stylesheet and a script that makes the box required while its option is chosen and not disabled; without script the box still shows and hides.
- `custom_form.php`: `pg_cf_other_option_values()` lets the mark pass the option check; `pg_cf_other_error()` refuses a chosen "Other" without text on submit (not on Save for later) and a text over 200 characters: The text is ignored while "Other" is not chosen.

## How is the answer stored and read?
- After every check, `pg_cf_other_answer()` puts "<label>: <text>" (the label alone without text) in the mark's place, in a check box group's list too; a form sent back still has the mark, so the option stays chosen.
- Submitted Forms, the export, the mails and the API show that text. `pg_cf_other_text($field, $value)`: the typed text ('' for none, null for an option), what the summary counts under "Other".
- A condition on the field ("Show this field if …") sees the mark `pg-other` while the form is filled.
- Edit Submitted Form lists a stored "Other" answer as its own chosen option, as given; Save writes it back (`ui/form-option-values.md`).
- Not handled: a record saved for later and opened again shows no radio chosen for an "Other" answer (the stored text is no option).

Related: docs/memory/designer/custom-form-picture.md, docs/memory/designer/custom-form-surveys.md, docs/memory/designer/form-survey-fields-hunt.md
