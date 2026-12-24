---
name: assistant-bulk-work
description: Work given out or changed as one bulk card (AA5): task and plan_item rows of a bulk create, a change of many tasks by filter, refused rows named on the card, Undo of the whole card
---

## What is one card of work?
- A bulk change (`includes/workspace/bulk.php`) of the kinds `task` and `plan_item`: rows of new records, or one change of the records a filter names. Each row is checked and written by the functions a single proposal uses (`assistant-whole-task.md`).

Related: docs/memory/workspace/assistant-whole-task.md, docs/memory/workspace/workspace-bulk-create.md, docs/memory/workspace/workspace-bulk-step.md
