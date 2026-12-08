---
name: workspace-api-flow-templates-person-actions
description: GF7 in the API: a flow's draft saved as a site template, renamed, binned (tools); Run now, a job stopped, its question answered, its run undone, a change undone (the person's session only, no tools)
---

## Which routes save, rename and bin a site template?
- `POST /workspace/flows/{id}/template` (`workspace.flow_templates.create`, 201), `POST|PATCH /workspace/flow-templates/{key}` (`.update`), `DELETE /workspace/flow-templates/{key}` and its `POST …/delete` twin. Handlers in includes/workspace/api_flows.php; all `workspace:write`, dry run, MCP tools (a template holds no secret and never runs).
- They write through the panel's own `ws_flow_template_save()`, `ws_flow_template_update()`, `ws_flow_template_bin()` (flow_templates_saved.php). The checks were split out as `ws_flow_template_save_check()` and `ws_flow_template_update_check()`, which the panel functions call too.
- Create needs edit access on the flow (403 otherwise). Rename and bin: the saver or Manager (2) and above; a built-in key, another's template or a binned one is a 404 "Flow template".
- `WorkspaceFlowTemplate` gained `saved`, `saved_category`, `source_flow_id`, `may_change`; GET /workspace/flow-templates lists the saved ones beside the built-ins (category `saved`).

## Which routes are the person's own actions?
- `POST /workspace/flows/{id}/run-now` (`workspace.flow_runs.now`): Run now of a live timed flow through `ws_flow_run_now()`; edit access, token as in a start; not live, not timed or schedule over is 409 `not_runnable`.
- `POST /workspace/assist-jobs/{id}/stop`, `…/questions/{item_id}/answer` (answer, leave), `…/undo` (Undo this run, answers `WorkspaceAssistJobUndo`: job_id, done, failed, text), in includes/workspace/api_assist_jobs.php, through `ws_assist_card_stop()`, `ws_assist_answer()`, `ws_assist_undo_run()`.
- `POST /workspace/changes/{id}/undo` (`workspace.changes.undo`) in api_resources.php, through `ws_agent_change_undo()`; a record changed since is 409 `stale`.
- All five carry `'mcp' => false` and call `ws_api_own_words_only()` first: team devices session only, as publishing a flow. New checks `ws_flow_run_now_check()`, `ws_assist_card_stop_check()`, `ws_assist_answer_check()`, `ws_agent_change_undo_check()` give the statuses and are called by the panel functions too.
- The job routes are not picked by the flows module with the Workspace off (their ids start `workspace.assist_jobs.`), as the job read is not.

## Tests
- tests/workspace_api_flow_person_actions_test.php; tests/automation_flows_api_test.php counts the flow routes (`automation-flows-api.md`).
