---
name: workspace-flows-assist-deciders-api
description: A change of an assistant's job approved over the site API is decided as in the panel: one function for both doors, in whose name the record is checked, what a refusal says, can_apply and can_dismiss
module: assistant_panel
---

## Who approves a job's change over the API?
- Whoever approves it in the panel. `POST /workspace/changes/{id}/apply` and the card's button go through `ws_change_apply()` to `ws_assist_decide()`; the API has no rule of its own about the record.
- Architect (2026-12-31, channel message 13999): two doors do not hold two rules, for that is where access faults come from.

## What does the API still ask beside it?
- The route's scope (workspace:write), a caller signed in on a device, and the team devices session where `ws_api_proposal_decision_gate()` says so ([[workspace-api-callers]]).

Related: docs/memory/workspace/workspace-flows-assist-deciders.md, docs/memory/workspace/workspace-change-said-by-right.md
