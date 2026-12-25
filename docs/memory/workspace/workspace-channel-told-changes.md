---
name: workspace-channel-told-changes
description: What a channel is told of a change, field by field (value, label alone, nothing): the one function every text asks, the settings that read "changed", a change box's request
---

## What is the rule?
- What a channel is told about a change never holds more than each of its readers could open on the record itself.
- Decided 2026-12-25: a submitted form's answers are named by their field, a setting that holds a person's address or number reads "changed", and a change box's request leaves out what the decision would. Requests and decisions already posted stay as they are.

## Which function decides?
- `ws_change_decision_says($type, $name, $action, $named, $own)` in `change_names.php`: `value`, `label` or `''`. Asked by `ws_change_decision_text()`, `ws_scheduled_change_said()`, `ws_quick_edit_save()`, `ws_quick_create_save()`, `ws_bulk_summary()` (`ws_change_bulk_values_said()`) and `ws_change_asked_said()`. A new such text asks it too.
- In the person's own talk with an assistant (`ws_ai_pk_own_talk()`) the values stay.
- Search, exports, notices, the Decision Timeline and webhooks read the message, so they say the same.

## What of a kind nobody decided about?
- Its kind, no value and no name. `ws_change_decision_kinds()` lists every kind the proposals know: `named` everywhere, `place` in the channel it is kept in, `own` in the person's own talk; a kind in none fails `test_workspace_change_names_every_kind_is_decided`.

## What does the `place` list say elsewhere?
- The kind and, for a change, which fields changed; no value. An e-mail answer (`mail_reply`): that one was drafted or sent (`ws_change_decision_answer()`). Its place is its conversation's channel (`ws_change_decision_place()`).
- An e-mail conversation has no number in any text (`ws_change_decision_numbered()`); the lists of decisions and `/workspace/changes` give its id by the same rule. A refusal on a card (`error`) is read by the whole channel too.

## Which settings read "changed"?
- `ws_change_decision_unsaid()`: a user's E-mail; a product's two BCC addresses; a new form's E-mail to notify; a shipping method's Carrier tax number; every field of a verified shipping address; a submitted form's answers. The recipient an order is marked shipped for is not told at all (`ws_change_decision_left_out()`).
- Shown, as every reader of the record sees them: a campaign's From and Reply-to, the organization's address in Site Settings, an event's location.
- A new field of kind `email` that gives its value fails `test_workspace_change_names_every_address_field_is_decided`.

## What is said of a submitted form?
- The answers that changed, by label, else field name: "Phone, City, and 2 more: changed" (`ws_change_answer_labels()`). A field hidden from the visitor (`office_use_only`), a signature, a file, one the form has no field for and those past the tenth are counted; with none named, "Answers: 3 changed". Complete keeps its value.
- A new or a deleted one: the record alone, as a verified address (`ws_change_decision_record_alone()`); a deleted one is "Form #12".

## What does a change box's request say?
- `ws_step_change_told()`: the record as a decision names it (a tag by its number, "Contact #4") and the fields, each value only where the decision gives it: "Change Contact #4: E-mail, Phone". Trying the box says the same words.
- The flow's owner alone reads the whole change: `ws_step_change_asked_whole()`, in their notice and on the approval card ("Only you see this"). It is read when shown, with the rights they hold now, and is empty once the request is decided, for anybody else and when they may not make the change any more.
- The approvals API does not carry it.

## Where is it tested?
- `tests/workspace_change_names_test.php`, `tests/workspace_scheduled_change_said_test.php`, `tests/workspace_flow_steps_test.php`.

Related: workspace-change-names.md, workspace-flows-member-change.md, workspace-quick-edit-drawer.md
