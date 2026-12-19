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

## What is left open?
- A filled value with a typed `@username` still becomes a person's mention in the box's message, as in every flow message (`ws_step_fill_value()` in steps.php neutralises `<`, not `@`). Whether flow values may mention people is a product question for all message boxes.
- An assistant box with "May publish" on or MCP reading tools stays tier 1 unless it applies; whether publishing a page needs a tier is a product question.
