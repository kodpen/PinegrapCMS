---
name: workflow-tables-choice-removal
description: A status choice taken away from a Data table's column asks which choice its rows take; rows, deleted rows, flow conditions and Data widget Filters follow in one transaction (wtable_choices.php)
---

## What happens to the rows of a choice that is removed?
- Architect (2026-12-23, #18896): the save asks which choice they take, "Leave empty" included, and says how many rows move. Over the API and MCP a removal without a target is refused with the count; an explicit empty target is "Leave empty".
- Written as a type change is: one transaction, deleted rows too, each changed row's revision moved on, no row event.

Related: docs/memory/workspace/workflow-tables-column-type.md, docs/memory/workspace/workflow-tables-type-change-flows.md
