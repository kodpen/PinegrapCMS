---
name: task-label-names-hunt
description: Task label names: taken case not counted by the general and the Turkish rule (ws_label_names_same(), task field names too, bringing a label back); a refused label write answers save_failed
---

## When is a label's name taken?
- When another label of the same place (archived ones included) has it with case not counted, by the general rule or by the Turkish one: `ws_label_names_same()` in `ws_label_fields_check()`. İade is iade, İADE is iade, IŞIK is Işık, IDEA is idea.
- Letters are not folded beyond case: kır and kir, Kır and Kir stay two names (unlike `ws_fold()`, which a search uses).

## What did it fix?
- `mb_strtolower()` alone turns İ into i and a combining dot, and I into i, so a team label "İade" was saved beside "iade" and "IŞIK" beside "Işık". `/task #iade` (`ws_command_typed_labels()`) then found two labels of that name and put on neither, leaving the word in the title.

## What read clean, and what was left?
- Read clean: `ws_label_name_clean()`, the limits, `ws_task_labels_pick()`, the tone checks.

## Does bringing a label back from the archive follow the rule?
- Yes: `ws_label_archive()` reads the place's active names and asks `ws_label_name_in_use()` (409 `name_taken`). Before, it compared with SQL `LOWER()`, so an archived "İade" came back beside an active "iade" (a pair saved before the rule above); fixed in #16010.

## What does a label write the database refused answer?
- `ws_label_save()` and `ws_label_archive()` read the query's `false` and answer `save_failed` (status 500, "The label could not be saved."); the API answers 500 `server_error`.
- Before, a refused insert gave id 0 and was answered as saved: a board import put label 0 on its tasks, and `PATCH /workspace/labels/{id}` and the archive route never read the result.

## Do task field names follow the same rule?
- Yes: `ws_task_field_rules()` in `task_fields.php` compares a new or renamed field's name with the channel's other fields through `ws_label_names_same()` (409 `name_taken`). A field "İade" is refused beside "iade", "IŞIK" beside "Işık"; kır and kir stay two fields, and a field may change the case of its own name.
- Before, it used `mb_strtolower()` alone, so two fields "iade" and "İade" could sit in one channel.

Related: docs/memory/workspace/workspace-task-labels.md, docs/memory/workspace/workspace-task-labels-places.md
