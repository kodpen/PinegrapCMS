---
name: agent-flows-start
description: Runs an application agent starts (flow_agent_box.php, A7b): the channel and tier check of workspace.flow_runs.start, a paused agent's key, the tier of every flow box
---

## When may an agent start a run?
- A paused or off app agent's key (no assistant then) is refused 403 by `ws_flow_start_agent_stopped()`, not taken as a plain application key; `ws_api_flow_agent_stopped_gate()` refuses it alike on cancel, retry and skip, box try, trial, Run now and share set/delete (`agent-flows-hunt.md`).
- `workspace.flow_runs.start` still refuses Claude, Pinegrap AI and MCP aliases (`ws_api_is_assistant()`), but an active `kind = 'app'` agent of the caller's application (`ws_flow_start_agent()`) passes on to a tier check made before the dry run stop.
- The run's channel (`channel_id`, else the flow's home) must have an allowed row for it (`ws_flow_start_agent_tier()`, 0 with none: refused), and `ws_flow_graph_tier()` of the version the run follows must be within that tier, else 403. A retry its token answers is not checked again.
- In a run an agent started, a change box that puts a product on sale or switches an offer waits for a person, whatever the tier: `sale-flags-ask-a-person.md`.
- Box tiers (`ws_flow_box_tiers()`): starts, reading and messages 1; task, task_open, row_add, row_set, approval, lead 2; email, task_digest, webhook, mcp, start_action, start_flow 3; a kind not listed 3 (the test fails until a new kind is classed).
- `ws_flow_box_tier()`: a change box its `ws_change_tier()`; a summary (`report`) mailed to addresses 3; an assistant box 2 when its job writes unasked (an area at Applies, or `on_close` Apply with one at Propose), 3 with `tier3` or `outside_texts` on, 2 with "May publish" or MCP reading tools (`ws_flow_assist_box_tier()`, the highest), else 1. Hunt: `agent-flows-hunt.md`.
- Owner decision behind it: an unattended flow acts in an agent's name up to the tier the channel's manager allowed (`workflow/decisions-made-workspace-7.md`).

Related: docs/memory/workspace/agent-flows.md, docs/memory/workspace/agent-risk-tiers.md, docs/memory/workspace/agent-flows-hunt.md
