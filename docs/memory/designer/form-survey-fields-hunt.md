---
name: form-survey-fields-hunt
description: Bug hunt of the Picture choice field, the "Other" option and the Summary tab of Submitted Forms (2026-12-11): what was fixed, what read clean, what was left
module: custom_form_kind
---

## What did the hunt look at?
- The Picture choice field, the "Other" option of choice fields and the Summary tab of Submitted Forms, as a visitor fills them and as a manager reads them, on a sandbox at 1,440 and 390 px, light and dark.

## What was fixed?
- Edit Submitted Form marked an "Other" answer "(not in the list)": `pg_submitted_form_keep_stored_options()` now takes the field and leaves an answer `pg_cf_other_text()` knows unmarked.
- The stars beside a rating's average drew in the text colour: the card printed `fg-warning-emphasis`, which Bootstrap 6 lacks; now `fg-emphasis-warning`.
- On a failed send a picture choice's error sat between the "Other" tile and its text box: `pg_form_mark_invalid_controls()` and the check script's `place()` treat `pg-picture-opt` as a row and put it last.

## What read clean?
- Site: tiles 3 a row, 2 at 390 px; the "Other" box shown only while chosen and required then; the server's "Please tell us …" and the kept text after a failed send; answers stored as "<label>: <text>", in a check box list too.
- Summary tab: every card kind (text, choice with "Other" texts, rating, scale, table, ranking, date), the empty period, a failed load, escaping, long labels at 390 px.

## What was left?
- The designer's canvas (Options panel "Add “Other”", "Choose", Try the form): the sandbox has no Design Studio design to open a form in; read only in code.
- A record saved for later and opened again (see `custom-form-other.md`).

Related: docs/memory/designer/custom-form-other.md, docs/memory/designer/custom-form-picture.md, docs/memory/ui/form-summary-tab.md
