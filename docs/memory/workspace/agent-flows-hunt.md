---
name: agent-flows-hunt
description: Bug hunt of the Ask an agent box and agent-started runs (flow_agent_box.php, 2026-12-19): assistant and summary box tiers, a paused agent's key, a late answer; what read clean
---

## What was fixed?
- The "Complete with an assistant" box read tier 1 whatever its Permissions tab said, so an agent allowed tier 1 started a flow whose job applied changes, deletions too. Now `ws_flow_assist_box_tier()`: 2 when an area is at Applies or "When the time ends" applies proposals, 3 with "Changes that cannot be undone" on.
- "Send a summary of counts" with e-mail addresses (`to`) read tier 1; it is an e-mail, now 3. A channel-only summary stays 1.
- A paused or switched-off app agent's key is no assistant, so `workspace.flow_runs.start` took it as an ordinary application key and started a flow of any tier. Now refused 403 (`ws_flow_start_agent_stopped()`, "@handle is not active on the Agents card...").
- An answer that came after the box's deadline was taken when it beat the hourly look. Now `ws_step_agent_late()` (request `answered_at` past `claimed_at + closes_in`) leaves on failed as at the deadline.

## What read clean?
- Every flow kind has a tier; an unknown kind is 3 and the test fails until a new kind is classed. A change box's delete, money and order status are 3. Loop and branch boxes are flat in `graph.nodes`, so all count; "Start a flow" and "Start a scheduled action" are 3, so the started flow need not be walked.
- The tier is read at each start from the version the run follows (`ws_flow_run_start_check()`), never cached; a draft's stronger box counts once published.
- A box waits on its own `agent:<id>` key only; settle is a conditional write from waiting; a run ended meanwhile settles skipped; a cancelled request settles once. The deadline counts from the claim (`ws_flow_step_claimed()`), in Unix seconds.
- The prompt's filled values keep `<` and `{` as text (no tags); a value naming another agent wakes nobody, as the box wakes only its own agent. Answers cut with `mb_substr()`; an empty answer is done with ''.
- An agent asking itself through a flow it starts: each round is a person's (the owner's) message, so the depth brake restarts, but the agent's hourly brake and the flow's hourly and open-run limits hold.

## How were the two open questions decided?
- Architect (2026-12-19, agent channel note 39): a run value filled into any message box mentions nobody: `ws_step_fill_value()` (target `message`) puts a word joiner after a typed `@name`, so `ws_mentions_typed()` and `ws_message_everyone()` miss it; the box's own typed text keeps its mentions; an e-mail address is untouched.
- Architect (2026-12-19, agent channel note 39): an assistant box with "May publish" on or an MCP server's reading tools is tier 2 (`ws_flow_assist_box_tier()`); applying stays 2, with `tier3` 3; the highest counts.
- Architect (2026-12-19, agent channel note 39): a paused or off agent's key is refused 403 with the start route's words on every flow route it can reach (`ws_api_flow_agent_stopped_gate()`): start, cancel, retry and skip, box try, trial, Run now, share set and delete.
- The deadline's own second is in time for an answer and for the hourly look alike (`ws_step_agent_past_deadline()`); before, the look timed out at the deadline while an answer then was taken.
- Tests: `tests/workspace_flow_agent_box_decisions_test.php`.
