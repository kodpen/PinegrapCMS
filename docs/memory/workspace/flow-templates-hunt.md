---
name: flow-templates-hunt
description: Bug hunt of the flow templates (flow_templates.php, the Workspace > Flows gallery and its setup panel): what was fixed, what read clean, what was left
---

## What was fixed?
- A scheduled action drawn as a flow (`ws_flow_graph_from_scheduled()`) whose follow-up on skipped used `{{result}}` read `{{node.step.text}}`, a box that never runs on the no arrow. The graph check refused it ("… does not come before it"), so the 2026.11.0 conversion refused the action every day and a draft opened as a flow could not be published. Now it reads the condition box that did not hold (`workspace-flows-from-scheduled.md`). Test `tests/workspace_flow_templates_hunt_test.php`.
- `POST /workspace/flows` with a template and answers made no table-reach check: an API caller got a draft naming a table the person does not reach, refused only at publish. It now runs the panel's `ws_flow_template_table_refusal()` with `ws_wtable_access()` (403, field `answers.table`; `workspace-flows-api-templates.md`). Test `tests/workspace_flow_api_templates_test.php`.

## What read clean?
- Every built-in template, with and without a channel open and with the assistant ones: no arrow to a missing box, every box but the pure ones (Constants, derived value) has an arrow in, every `{{node.<id>.…}}` names a box that comes before its reader, the `boxes` and `threads` counts match the graph, every setting names a box and key that is there.
- Motion: an arrow starts once both its boxes are in, threads after the last arrow, the panel last.
- `ws_flow_template_answers_check()`: missing, empty and wrong-type answers are refused with the setting as `field`; no setting is a number, so no "1.500" / "1,5" reading. Times are `HH:MM` of the site's zone (PHP's default zone is the site's).
- `ws_flow_template_apply()` only writes boxes still the template's; it adds no boxes, so a second apply writes the same values. A double click on Use or on Open on canvas / Publish now is held by the disabled button and by `draft_rev` (409).
- Table need, refusal and clearing; a binned or deleted table is null (`ws_wtable()` reads live rows only) and refused.
- The gallery hides a category with no template (`showGallery()`); every template text is in the shards (the existing test).
- Conversion: every scheduled step type maps to a flow kind; money conditions go back to major units.

## What was left?
- Saved templates offered whatever their boxes need: decided (option B), now listed dimmed with what to turn on (`workspace-flows-template-unusable.md`). One whose event the person may not wait for is still offered; publish refuses it.
