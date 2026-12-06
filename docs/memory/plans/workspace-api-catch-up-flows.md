---
name: workspace-api-catch-up-flows
description: Plan workspace-api-catch-up, the Flows chain GF1 to GF8: catalogue shapes, choice lists, an assistant job read, last and next run, events, draft patch, saved templates, the web address
---

## What is already there?
- The API saves a flow through the panel's own check (`ws_flow_save()`), so all 44 box kinds are accepted; `GET /workspace/flow-kinds` lists them. What lags is what a client is told. The write tools are at their 4,096 bytes: new guidance goes into the catalogue or a read route.

## GF1: the catalogue
- A shape for `condition.rule`, `split.arms`, `change.fields`, `report.metrics`, `web.fields`, `hours` and the assist box's settings, from the hints Pinegrap AI already gets (`ws_flow_ai_catalogue_hints()`).
- Wrong types put right (`assist.scope`, `never`, `web`, `checks`; `change.id`); `tell` on a start box listed; the values of `schedule.repeat`, `contact_group.way`, `assist.overlap`.
- `problems` on get and validate as the panel's (workspace and member problems, `warnings`); the route texts (start `web`, a task's `timeout`, the ten change types `assist_jobs.changes.propose` does not name).

## GF2: the choice lists
- New `GET /workspace/flow-choices`: the start events with their filters and `{{trigger.*}}` values (a channel's task fields too), the record kinds, fields and operators of a condition and a change, report counts, leave events, the limits, and the kinds the caller may use.

## GF3: an assistant job
- `GET /workspace/assist-jobs/{id}`: state, progress, log, question, tokens; `assist` on a run's step; `job_id` on `WorkspaceChange` and as a filter of the changes list.

## GF4: supervising
- `WorkspaceFlow` gains `last_run`, `next_run`, `changed` (draft differs from live); `GET /workspace/flow-runs` across flows with `status`.
- `workspace.flows.get` marks the owner's "flow finished" lines read for any caller: only the person's own session does.

## GF5: events
- `workspace.flow.run.started` and `.left`; `workspace.flow.changed` (made, published, paused, resumed, deleted); `waiting.for` filled when a box waits on an assistant or an agent. The alone-module pick is widened for the new name.

## GF6: a draft
- Boxes sent without a place are laid out (`ws_flow_tidy()`); `POST /workspace/flows/{id}/patch` changes boxes without resending the graph (`ws_flow_patch_apply()`); a flow proposed as a card keeps its frames and leave rules.

## GF7: templates and the person's actions
- A draft saved as a site template, renamed, binned.
- `'mcp' => false`, the person's session only, as publish and start are: "Run now" of a timed flow; a job stopped, its question answered, an applied change undone.
## GF8: the web start address
- A `web` start's address is read and renewed (`flow_web_start.php`) by the flow's owner from the team devices session only, `'mcp' => false`: the address starts runs in the owner's name, so no key and no connection reads it.

Related: docs/memory/plans/workspace-api-catch-up.md, docs/memory/api/api-mcp-no-tool-routes.md
