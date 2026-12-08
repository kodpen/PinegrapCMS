---
name: bug-hunt-areas-flow-agent-box
description: Bug hunt of the flow's Ask an agent box (2026-12-08): what was read, the two faults fixed (message cut before its tags grew, "@The agent" in a run's history), what was left and why
---

## What was read?
- `includes/workspace/flow_agent_box.php` whole, `tests/workspace_flow_agent_box_test.php`; read only: the box's run and fill in `steps.php`, `ws_agent_after_send()` and the brakes (`agent_queue.php`), the answer and fail routes (`api_agent_requests.php`), the model agent closes (`ai.php`, `model_agents.php`), `ws_mentions_typed()` (`refs.php`), `agentFields()` in `assets/js/workspace_flow.js` (held by open PRs).
- Read clean: settings and their limits, the check at publish and run, the request made in followed mode and read back by message and agent value, the wait key, the deadline from the claim, the quick-answer close after the wait is written, the guest-started refusal, the form list against the check's channel rows, the flow tiers.

## What was fixed?
- A prompt filled close to 4,000 characters failed the box with "Could not write in #channel: …": the box cut the message to the limit, then `ws_message_send()` turned the typed `@handle` (and any `@username`) into the longer `<@app:N>` / `<@user:N>` tag and refused the message as too long. The box now types the tags first and cuts after (`ws_step_agent_fit()`), dropping a tag the cut leaves half written. Test: `test_workspace_flow_agent_box_message_fits`.
- An agent paused while the box waited was written "@The agent answered." in the run's history: the settle read the handle only from an active agent and put the fallback after "@". It now reads the handle whatever the status (`ws_step_agent_handle()`); a deleted agent gives "The agent answered.", "The agent saw nothing to answer.", "The agent could not answer.". Test: `test_workspace_flow_agent_box_settlement_without_handle`.

## What was left, and why?
- The answer route closes a request as answered before it writes the reply and sets `reply_message_id`: a box looked at in that moment settles as "saw nothing to answer". The window is one request long and the fix belongs to `api_agent_requests.php`, outside the area.
- A box past its deadline leaves on failed but leaves the request open, so the agent may still answer in the channel later. Whether the box cancels its request is a behaviour choice, not a fault.
- The answer is given to the next boxes with its tags as written (`<@user:N>`); a box that sends it outside the channel shows them raw. Not changed: the same holds for the other boxes that read a message.
