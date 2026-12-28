---
name: workspace-flows-form-answers
description: Read a record with a form picked gives each answer as a value of its own (form_answer_<field id>); a row Add a row writes from them keeps the submission's link
---

## What does "Read a record" give for a form?
- Kind "Submitted form" takes a form (setting `page_id`, the form's page; 0 for none). Picked, the box gives one value an answer, `form_answer_<field id>`, under the field's label, every type but file upload, signature and information. With none it gives what it gave before.
- An answer that points at a record, a product or a page gives its code or id, and its title as `form_answer_<field id>_title`. The flow details of POST /workspace/flows (`api.php`) and the hint an assistant reads (`flow_draft.php`) name both.
- By the field's id: a renamed field keeps its value, two fields of one name are two values, an added field is offered at once. A removed field's value is empty in a live flow, and the draft names it as a problem.
- A date is `Y-m-d`, a date and time `Y-m-d H:i`, a time `H:i`; several choices are one text, "A, B"; a formatted text area is plain text.
- A submission of another form is read as not there (`found` 0). A form the flow's owner may not edit is not offered, and refused at publish and at each run.
- In the quick setup a form's start has a "Form" list; the form picked there narrows the start and is the read box's form.
- Answers past what a run keeps of one box (`WS_FLOW_RESULT_BYTES`): `answers`, the one text of all, is left out first; still too long, the box fails instead of losing one silently.

## How does an answer go into a column?
- A cell that is one answer alone is read for its column (`ws_flow_form_answer_cell()`): a number and an amount as typed on the site, a date by the site's date order, a status by its label, a check box as a tick, several choices as a list's items.
- The text typed beside an "Other" option, commas and all, is one item, as is an option renamed since that holds a comma. Words older than a date or time field are given whole, so a date column refuses them (#22658).
- One that does not fit, or longer than a text cell, fails the box with the column's name; nothing is cut. A text that begins like a formula stays that text (the CSV download guards it).

## How does the row keep the submission's link?
- "Add a row to a table" that reads an answer writes `{"kind": "form", "id": <submission id>}` into a record link column: the one the box fills itself when it names that submission, else the first empty one that takes submitted forms. No such column: refused at publish and at each run. No submission read: the box fails, no row.
- A deleted submission finds the rows by `ws_refs` (`source_type` `wtable_row`, `ref_type` `form`, `ref_id` the submission) and checks the link cell itself.
- The cell does not say who wrote it; the row's mark does: which row goes with a deleted submission is in `workflow-tables-flow-added-rows.md`.
- Not tied: "Change a row of a table" (the row may be the team's), and an answer that went through a flow's variable or Pinegrap AI's answer.

- Tried on a sandbox (#18115): both ways of setting it up, the trial, real submissions. The canvas's words come with `ws_flow_record_get_kinds()` (`forms`, `words`), not `ws_flow_js_strings()`.

Tests: `tests/workspace_flow_form_answers_test.php`.

Related: docs/memory/workspace/workspace-flows-record-get-box.md, docs/memory/workspace/workspace-flows-table-boxes.md, docs/memory/workflow/decisions-made-product-279.md
