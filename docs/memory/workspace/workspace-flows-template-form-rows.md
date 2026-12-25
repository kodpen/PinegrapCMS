---
name: workspace-flows-template-form-rows
description: Ready flow form_rows "Form answers into a Data table" (FD5): its three boxes, the setup's form, table and answer-per-column questions, what the server refuses, when it is dimmed
---

## What does it do?
- `form_rows` in `ws_flow_templates()` (category Site): form.submitted → Read a record (the submission) → Add a row to a table. Each submission becomes a row, and the row keeps the submission's link by itself (`workspace-flows-form-answers.md`).
- An answer its column does not take fails the run and the flow's owner is told; the template adds no box for it.

## What does its setup ask?
- Form (setting type `form`, written to `page_id` of the start and of the read box), Table (`table`), "Which answer goes into which column" (`cells`: column id => field id). These three are enough to publish.
- The table list holds only tables the person may change that have a free record link column taking submitted forms and a column an answer goes into; the field's help says so.
- One list per column of the types in `ws_flow_template_cell_types()` (text, number, money, date, status, checkbox, list). A person or row link column is filled on the canvas. An answer named as the column is comes chosen.

## What does the server check?
- `ws_flow_template_answers_check()` turns `cells` into the row box's cells (`ws_flow_template_cells_text()`), at least one.
- `ws_flow_template_form_refusal()`, for the setup panel and `POST /workspace/flows` alike: a form the person may read (403 on `form`), columns of the table, fields of the form (422 on `cells`), a column for the link (422 on `table`).

## When is it dimmed?
- Code `form_rows`: a row box with no table yet, while the person has no form with answers or no such table (`ws_flow_template_form_rows_ready()`). The Flows screen passes the lists it already read, so nothing is read twice.

## What was wrong in every template's setup?
- Placing a flow focuses its first box, which chooses it: its settings card then covered the setup panel. `setupPanel()` lets the box go first.
- On a phone a flow opens as a list, and the panel stood in the hidden canvas. It now stands in `.wsf-main`, above the list (`position: static` under 768 px).
- A refused question stays marked only until it is answered.

## What does a money cell's help say?
- In a row box's cell: a form's answer goes in as written, any other value in minor units (`fl_rows_cell_money_help`). A condition compares in minor units and keeps `fl_rows_money_help`.

Tests: `tests/workspace_flow_template_form_rows_test.php`.

Related: docs/memory/workspace/workspace-flows-form-answers.md, docs/memory/workspace/workspace-flows-template-setup.md, docs/memory/workspace/workspace-flows-template-unusable.md
