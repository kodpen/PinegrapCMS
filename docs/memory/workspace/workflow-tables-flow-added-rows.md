---
name: workflow-tables-flow-added-rows
description: The row a flow added to a Data table goes with its submission (retention rule or erasure): the flow mark on ws_wtable_rows and its bin, which linked rows stay, where the two counts are shown
module: privacy
---

## Which Data table row goes when a form submission is deleted?
- A row the flow box "Add a row to a table" wrote, whose record-link cell names the deleted submission, and its copy in the table's bin; by a retention rule and by a person's erasure alike.
- A linked row without the mark (typed, imported, sent through the API, duplicated) stays.

Related: docs/memory/workspace/workspace-flows-form-answers.md, docs/memory/workspace/workflow-tables-bin.md
