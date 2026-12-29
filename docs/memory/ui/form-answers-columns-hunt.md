---
name: form-answers-columns-hunt
description: Bug hunt of the answers of a form (2026-12-28), as columns of Submitted Forms, on Edit, in a file and in a Data table row a flow writes: what was fixed, read clean, left
module: submitted_form_list, submitted_form_import, import_cell
---

## Which area was it?
- What steps FD1 to FD6 of the features-merged plan built: `ui/submitted-forms-answer-columns.md`, `core/import-cell-reader.md`, `ui/submitted-form-edit-look.md`, `workspace/workspace-flows-form-answers.md`, `workspace/workspace-flows-template-form-rows.md`, `workspace/workflow-tables-flow-added-rows.md`.

## What was fixed (#22658)?
- Import: an answer typed beside "Other" with a comma became several answers.
- "Correct existing records" refused every new "Other" answer as no valid option.
- Submitted Forms with the pages of one form name: every record's answer was read by the first page's field, so a date showed raw and a Reference as its code.
- A flow writing a list column cut an "Other" answer, and a renamed option holding a comma, into pieces.
- A flow cut words older than a date or time field to a date's length: "2026-10-29 or later" was written as that date.

## What was read clean?
- The cell reader, date orders, character sets, headings, repeated columns, the undo file; formula guard of the CSV; the Excel export of a text in a date column.
- Edit and Add: fields made again, removed options, answers older than the type, two people on one record.
- A flow's row with an erased, expired or deleted submission; the link column; answers of a removed field.
- Tried on a sandbox: import, correction, the list with two pages of one form name, the flow's reading.

## What was left?
- An "Other" text that names an option after a comma ("Other: green, Blue") cannot be told from two answers in a file or a flow: it is read as two.

Related: docs/memory/ui/submitted-form-overview.md, docs/memory/workflow/bug-hunt.md
