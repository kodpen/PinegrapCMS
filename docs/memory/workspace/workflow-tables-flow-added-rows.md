---
name: workflow-tables-flow-added-rows
description: The row a flow added to a Data table goes with its submission (retention rule or erasure): the flow mark on ws_wtable_rows and its bin, which linked rows stay, where the two counts are shown
module: privacy
---

## Which Data table row goes when a form submission is deleted?
- A row the flow box "Add a row to a table" wrote, whose record-link cell names the deleted submission, and its copy in the table's bin; by a retention rule (form submissions, passive contacts) and by a person's erasure alike. Also when a person edited the row later (`workflow/decisions-made-product-289.md`).
- It stays when its link cell was emptied, or its link column was deleted: the row no longer names the submission.
- A linked row without the mark (typed, imported, sent through the API or a live page, duplicated, or added before step 11.0.350) stays. Its cell keeps the id and shows "Deleted record", as a link to any deleted record does (`ws_refs_resolve()`).
- A submission deleted by hand in the panel takes no row; the decision covers the two paths above.

## How is the mark kept?
- `added_by_flow` on `ws_wtable_rows` and `ws_wtable_row_bin` (step 11.0.350): the flow's id, 0 for every other write; read and written behind `ws_wtable_flow_mark_ready()`.
- `ws_wtable_row_create()` takes it as an argument of its own, passed by `ws_step_row_do()` alone. It is never read from `$input`, which an API caller fills. An edit does not touch it; the bin and a restore keep it.
- No API answer and no webhook carries it.

## How are the rows found and deleted?
- `pg_privacy_wtable_form_rows()` (`includes/fn/privacy.php`): a table's rows by `ws_refs`, a binned row by its JSON (it has no tags); the link cell decides.
- Erase entries `ws_wtable_added` and `ws_wtable_bin_added`, before `forms`, whose ids find them; the forms rule names both. A row that goes whole is left out of `ws_wtable_cells`, so it counts once.
- The row is deleted for good through `ws_wtable_row_delete_store(..., $to_bin = false)`: positions, `row_count`, tags and row links to it follow. Webhooks get `workspace.wtable.row.deleted` (id and position); no flow is started, as its event would keep the cells. A table in the bin announces nothing.

## Where are the counts?
- By table name, rows that go and rows "Linked but kept" (the bin counts with its table): a card on `privacy_erase.php` before and after the erasure, and the export (`table_rows` in the JSON's Workspace section, a table in the PDF).
- The retention job writes the deleted rows by table name to the Site Log, once a tick, with nothing of a row; the rule's dry run counts them in all.

Tests: `tests/privacy_wtable_form_rows_test.php`.

Related: docs/memory/workspace/workspace-flows-form-answers.md, docs/memory/workspace/workflow-tables-bin.md, docs/memory/core/personal-data-erasure.md, docs/memory/workflow/decisions-made-schema-82.md
