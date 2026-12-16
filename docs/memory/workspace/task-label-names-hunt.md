---
name: task-label-names-hunt
description: Bug hunt of task label names: a name is taken case not counted by the general and the Turkish rule (ws_label_names_same()), what read clean, what was left
---

## When is a label's name taken?
- When another label of the same place (archived ones included) has it with case not counted, by the general rule or by the Turkish one: `ws_label_names_same()` in `ws_label_fields_check()`. İade is iade, İADE is iade, IŞIK is Işık, IDEA is idea.
- Letters are not folded beyond case: kır and kir, Kır and Kir stay two names (unlike `ws_fold()`, which a search uses).

## What did it fix?
- `mb_strtolower()` alone turns İ into i and a combining dot, and I into i, so a team label "İade" was saved beside "iade" and "IŞIK" beside "Işık". `/task #iade` (`ws_command_typed_labels()`) then found two labels of that name and put on neither, leaving the word in the title.

## What read clean, and what was left?
- Read clean: `ws_label_name_clean()`, the limits, `ws_task_labels_pick()`, the tone checks.
- Left: bringing an archived label back compares with SQL `LOWER()` (the column's collation); a task field's name (`ws_task_field_rules()` in `task_fields.php`) still compares with `mb_strtolower()` alone.

Related: docs/memory/workspace/workspace-task-labels.md, docs/memory/workspace/workspace-task-labels-places.md
