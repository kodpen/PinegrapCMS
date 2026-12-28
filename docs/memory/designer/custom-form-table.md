---
name: custom-form-table
description: The "Table question" form field (kind table, board N3): each row a radio field of its own listed as "Table · Row", the markup, the Rows and Columns panel lists, the phone cards, what is stored
module: custom_form_kind
---

## What does a "Table question" store?
- Each body row is a radio group and a form field of its own, named after its statement; the columns are every row's options and the stored answer is the column's text. Drawing: board N3 of `form-new-fields-drawing.md`; built by FF3 (`custom-form-surveys.md`).
- The row's first radio carries the kind `{"is": "table", "table": <id>, "row": <statement>}` in `form_fields.rules`, on a radio group only (type stays `radio button`). The id is the table's `data-pg-table` (`pg_cf_table_id_clean()`: letters, digits, `_`, `-`, at most 40; without it there is no kind); the statement is plain, one line, at most 200 characters (`pg_cf_table_row_clean()`, twin `_cfTableRowClean()`).
- A refused row's error text goes last in the row's statement `th`, on the server and in the browser, never into an answer's cell; the browser's message names the row "Table · Row" as the server does.
- A required table asks every row: the "Required field" switch of any row sets `required` on every radio of the table. The site's option check of `custom_form.php` refuses an answer that is not a column, as for any radio group.

## How is a row named and listed?
- `_pg_cf_controls()` labels the row "Table · Row": the legend of the fieldset around the table, " · ", the statement (`pg_cf_table_row_label()`; the statement alone without a legend). Submitted Forms, the export, the mails and the API show that label and the column text as stored.
- In the designer `_cfControls()` treats each `<tr>` of a table question as the group (`fieldset`), so `_cfEnsureNames()` keeps one name a row and suggests a new name from the statement; `_cfLabelSource()` gives the kind `row` (the "Form label" box edits the statement, the lists read "Table · Row").
- `_cfTableSync()`, first in `_cfEnsureNames()` (on a drop and before a save), writes each row's kind from the statement drawn in the row, gives a copied table a new id, and makes each radio answer its column's head, so a head typed over in its own cell is what is stored (not while a head is empty or double).

## What is its markup?
- Palette item "Table question" (`CF_PALETTE.table`, after "Scale question"): `fieldset > legend + table.table.align-middle.pg-table[data-pg-table=<id>]`; `thead > tr` an empty cell and `th[scope=col]` an answer each; each `tbody > tr` a `th[scope=row]` statement and a `td` an answer holding `input.form-check-input[type=radio]` + `label[for]` with the column text. Starts with two rows and three columns (Disagree, Neutral, Agree).
- Form Field panel: "Rows" and "Columns", each a list of text boxes with a remove button and "Add row" / "Add column" (`_cfTableEdit()`). A column is one cell in every row, so every row keeps the same answers; a renamed column rewrites every row's radio value and label and the rules waiting for it (`_cfTableAnswer()`).
- At least one row and two columns stay, and two columns never share a text. A removed row's field leaves the form as any removed field does. The Options panel is not shown inside a table question.

## How is it drawn?
- `pg_cf_table_css()`: the whole cell (44 px high) is the radio's label, its text read by a screen reader only; under 576 px the head is hidden and each row is a card, the statement first and the answers one under the other with their text. No script.
- The canvas has the same text in `IFRAME_CSS` (a test compares them), plus a rule that keeps a cell's label wrapper in the flow so the radio can be picked.
- Site: the custom form widget adds `pg_cf_table_assets()` (the stylesheet only) once a page when the output has `data-pg-table`.

Related: docs/memory/designer/custom-form-kind.md, docs/memory/designer/custom-form-scale.md, docs/memory/designer/form-new-fields-drawing.md, docs/memory/designer/custom-form-surveys.md
