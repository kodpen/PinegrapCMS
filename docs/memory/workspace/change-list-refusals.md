---
name: change-list-refusals
description: Why a proposed list value (a form's fields, a poll's choices, answers, an offer's conditions, a product's options) is refused, told with the entry and what is wrong with it
---

## What does an assistant read when a list it proposes is refused?
- The entry and its fault, never "does not have a value of the right kind" alone: `ws_change_list_refusal()` (`includes/workspace/change_list_refusal.php`), asked by `ws_change_value_refusal()` before its general sentence.
- Symptom (issue #22873, PR #22882): Pinegrap AI could not propose a form. Every shape of `fields` got the general sentence, so it gave up after four to seven tries.

## Why was the reason lost?
- `ws_change_value()` answers null for a refused value, and `ws_assist_fn_value()` turned the sentence of `ws_assist_fn_fields()` into that null. `propose_form` of a job reads the sentence itself, so a job never had the fault.
- The kind's guide did not say what stands inside `fields` either: `ws_ai_changes_guide()` had no shape for the value kind `form_fields`. It names the parts and the types now (`ws_assist_fn_guide()`).

## Which value kinds say their fault?
- `form_fields`, `lines` (a poll's choices), `images`, `task_items`, `answers`, `objects`, `options`, `bundle_items`. `variants`, `price_rules` and `erp_lines` had sentences of their own already.
- A new value kind that is a list: give it a shape in `ws_ai_changes_guide()` and a case in `ws_change_list_refusal()`. A refusal without a case falls to the general sentence.

## What of a part a form's field does not have?
- Refused by its name (`options`, `other`), not dropped: before, the form was made without it and nobody was told. The "Other" option is set on the form once it is made.

Tests: `tests/change_list_refusal_test.php`. Related: workspace-flows-assist-form-new.md, workspace-record-changes.md, assistant-change-kinds-on-demand.md
