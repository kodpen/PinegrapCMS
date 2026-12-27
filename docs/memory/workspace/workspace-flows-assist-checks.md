---
name: workspace-flows-assist-checks
description: The checklist in the assistant box's instruction (AB27): "[ ]" lines, the tool mark_checks, the log line, the card row "3 / 3", the value checks, a check not met keeps a change proposed
---

## What is a check?
- Every line of the instruction starting with "[ ]" (`ws_assist_checklist()`, at most 20, 255 characters each); the box keeps them as `checks` in `ws_step_assist_normalize()`, read from the instruction as the author wrote it: a value's text adds no check. The note under the Instruction field says so (`fl_assist_checks_note`, `assistChecksNote()` in `workspace_flow.js`, found by its caption so it stays beside "Ready instructions").

## How does the assistant mark them?
- Tool `mark_checks` {type, id, checks [{met, why}]}, offered to a job that may propose anything; one mark per check in order, a reason for each not met (`ws_assist_checks_marks()`). Id 0 marks the new record of the turn.
- Logged as kind `checks` {record_type (item kind), record_id, request, met, of, missed (first reason, 200 characters)}; the job record shows "Checks marked" with the count. `ws_assist_checks_of()` keeps each record's last marks.

## What does the card show?
- `ws_assist_checks_card()`, called in `ws_assist_cards_map()` after the second pair of eyes: a marked record's row gets the pill "3 / 3" (teal all met, amber not) unless it has another state pill than "Applied", and its line ends with "3 / 3 checks met" or the reason. Rows are found by change id, item rows by title.
- The value `checks` for the boxes after (`ws_assist_result_data()`): "<title>: 2 / 3 · <reason>", a line each.

## When does a check lower the level?
- "Applies" becomes "Proposes" for a change whose record has a check not met, or was not marked in the change's request (a new record: any marks of its request) - `ws_assist_checks_held()`. Asked from `ws_change_apply_check()` only while a job applies its own changes (`ws_assist_applying()`), so the change stays pending and the log has "not applied" with the reason; a person's approval is never held.
