---
name: forms-stronger-steps-2
description: Steps FF1 to FF6 of plan forms-stronger, the new form fields: the kind key with star rating, scale, table question, ranking, picture choice, the "Other" option
---

## Where is the plan?
- `forms-stronger.md`. Its holder, the architect, marks lines `free`. The drawing: `designer/form-new-fields-drawing.md`, one board a step.

## What does every field step do?
- The palette item (`CF_PALETTE`, `CF_PALETTE_ORDER`) with its starter markup, its panel rows, the site's draw in `pg_cf_apply_field_bindings()`, the site's check in `custom_form.php`, and how Submitted Forms, the export, the mails and the API show the answer.
- A test `tests/custom_form_<field>_test.php` with a parity case; a screen check of the canvas and the site at 1440 and 390 px.

## Which steps?
- FF1 (M, `free`) The kind key and "Star rating": board N1.
  - A field's kind is `rules.kind = {"is": "rating", …its settings}`, cleaned by `pg_cf_rules_clean()`; a field without it is what its control says, as today.
  - The rating is a radio group of 1 to N drawn as stars: its type stays `radio button`, its options are the numbers, so today's option check refuses anything else.
  - `pg_cf_field_kind($field)` (pure) is what the later steps and the summary read; Submitted Forms shows "4 / 5".

- FF2 (S, `free`) "Scale": board N2. After FF1. A radio group of From to To with kind `scale` and the two end texts.

- FF3 (M, `free`) "Table question": board N3. After FF2.
  - Each row is its own radio group and field, named after the row; the kind `table` carries one table id and the row's text, so the lists show "Table · Row".
  - Adding, renaming and removing a row or a column keeps every row's options the same; a removed row's field leaves the form as any removed field does.

- FF4 (M, `free`) "Ranking": board N4. After FF3.
  - One field; the answer is the options in order, one per line. The site refuses an answer that is not every option once.
  - Without script each row shows a place pick list; with script the grip and the two buttons.

- FF5 (M, `free`) "Picture choice": board N5. After FF4.
  - A radio group or check boxes whose options carry a picture from the media picker; the Options panel gets the "Picture" cell. The stored answer is the option's text.

- FF6 (M, `free`) The "Other" option: board N6. After FF5.
  - `rules.other` on a radio group, check boxes or a picture choice; its text box is part of the group, never a field of its own (`_pg_cf_controls()` and its twin).
  - The site takes a text of up to 200 characters in place of an option only while the switch is on; the answer is stored with the mark the summary reads.

Related: docs/memory/plans/forms-stronger.md, docs/memory/designer/form-new-fields-drawing.md, docs/memory/designer/custom-form-overview.md
