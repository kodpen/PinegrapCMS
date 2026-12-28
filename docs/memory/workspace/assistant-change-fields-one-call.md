---
name: assistant-change-fields-one-call
description: propose_change with several fields in one call (fields), every kind: each checked, all refused or missing ones named at once, the job's gate, stock, the measured saving
---

## How does an assistant give a record several fields?
- `propose_change` takes `fields`, a JSON object of field => value, for every kind and for a new record above all; `field` and `value` still give a single one. Its text and the job's tool say "One call a record". `includes/workspace/ai_change_fields.php`, loaded by the call.
- Symptom: the tool said "Call it once per field", so one new product with six values took six calls, and the whole conversation was sent again each time.
- Claude and applications: `workspace.changes.propose` always took a whole `fields` object.

## Is each field still checked?
- Yes, in `ws_ai_propose_change()` one by one: the misread name, `ws_ai_propose_refusal()` (permissions, a record not read), the unit of a measure, the value itself; then `ws_changes_input()` over the whole, as for a single field.
- One refused field refuses the call and nothing of it is kept; one kept from an earlier call leaves (assistant-refused-field-leaves.md). The answer names every refused field with its reason, a shared reason once (`ws_ai_fields_refused()`). Checks of the whole record (a taken code, a product that does not fit its set) still name the first fault only.
- A new record that lacks required fields is kept, and all of them are named (`ws_ai_fields_missing()`). A kind whose `ws_change_create_check()` asks for more than its `required` lists it there too. A new record given in one call that lacks nothing and still fails is refused.
- An assistant's job: the gate is asked about all fields of the call (`ws_assist_tool_run()`); those outside its permission are named.
- A product's stock is a kind of its own: `quantity` alone becomes `stock`, beside other fields it is refused with that hint.

## What does it save? (measured 2026-12-26, sandbox)
- A new product with six fields, one search before it, five tools offered, a scripted model: 6 proposal calls and 820,341 characters sent in 8 turns before; 1 call and 298,920 characters in 3 turns after.

Tests: `tests/workspace_ai_change_fields_test.php`. Related: assistant-answer-counts.md, assistant-whole-task.md, workspace-change-moves.md
