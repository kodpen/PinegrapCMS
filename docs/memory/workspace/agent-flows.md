---
name: agent-flows
description: The flows part of the agent risk tiers (flow_agent_box.php, A7b): the Ask an agent box (kind agent); runs an agent starts are in agent-flows-start.md
---

## What does the Ask an agent box do?
- Step kind `agent` in `ws_step_kinds()`, functions `ws_step_agent_*` in `includes/workspace/flow_agent_box.php`. Settings (`ws_step_agent_normalize()`): `agent_id` (an active `app` or `model` row of `ws_agents`), `channel_id`, `prompt` (4,000, takes values, filled as a message), `closes_in` hours (24, 1-720). Outcomes done, failed; outputs `answer`, `message_id`, both held from non-editors (`ws_step_outputs_held()`).
- Check (publish and run, `ws_step_agent_check()`): the agent is active, allowed in the channel (`ws_agent_channel_rows()`), and the flow's owner may post there.
- Run (`ws_step_agent_ask()`): the owner writes `@handle prompt` in the channel (`ws_message_send()`, which asks nobody), then the box calls `ws_agent_after_send()` in followed mode with its agent's value, which makes that agent's request alone within the depth and hourly brakes; a value in the prompt that tags another assistant asks nobody. No request made (a brake held) fails the box at once. Else it waits on `agent:<request id>` (no `wait_event`, read through `idx_wait`).
- Symptom fixed (2026-11-13): the box only wrote the message, so no request was made and every run failed with "@handle was not woken; see the channel for why."
- Settled by `ws_step_agent_request_closed()`, called where requests close: the agent answer and fail routes (`api_agent_requests.php`), `ws_ai_deliver()` and `ws_ai_finish_fail()` (model agents). Answered: done, `answer` the reply without the asker's leading mention ('' for "no answer needed"). Failed or cancelled: `ws_flow_step_fail()`, which tries again or leaves on failed (`workspace-flows-retry-waiting.md`).
- The hourly look (`ws_step_agent_recheck()` from `ws_flow_step_recheck()`) settles what was missed and fails it past `claimed_at + closes_in`. A request closed (`answered_at`) after that deadline counts as no answer (`ws_step_agent_late()`), whichever comes first; the deadline's own second is in time for both (`ws_step_agent_past_deadline()`).
- A run value in the prompt mentions nobody (`ws_step_fill_value()`): a typed `@name` in it stays text, so it neither wakes another agent nor notifies a person.
- The message's typed mentions become tags before it is cut to the message limit (`ws_step_agent_fit()`); fixed 2026-12-08: a message cut first grew past the limit and the box failed with "Could not write".
- The box's sentence names the agent by `ws_step_agent_handle()`, whatever its status (a paused agent read "@The agent" before 2026-12-08); a deleted one is "The agent".
- What the agent does in its answer follows its own tier in that channel (`agent-risk-tiers.md`); the box adds no rights.
- Not a role-3 member kind. Canvas: `KINDS.agent` (system group), `agentFields()` / `agentMeta()`, offered while `FL.steps.agents` (`ws_step_agent_form_list()`: agents allowed in a channel the owner may write in, with those channel ids) is not empty.

## When may an agent start a run?
- `agent-flows-start.md`: the start route's checks and the tier of each box.

## What was not tried?
- A live agent answering a flow's question and a real agent start; the pure parts and the wiring are under tests/workspace_flow_agent_box_test.php.
