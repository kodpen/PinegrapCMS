---
name: dashboard-v2-ai-card
description: Dashboard Assistant card (cards/ai.php, pg_dash_cards_assistant.js): where its code is, which proposals count, which file tells of each part
---

## Where is it?
- `includes/dashboard/v2/cards/ai.php`; renderer `pgDash.renderers.ai` in `assets/js/pg_dash_cards_assistant.js` (bundle `pg_dash.min.js`); styles in the "Assistant card" section of `pg_dash.src.css`. Tests: `tests/dashboard_v2_ai_test.php`. Gate `workspace` (`pg_dashboard_workspace_rights()`).
- Parts: the two states `dashboard-v2-ai-card-states.md`, the digest `dashboard-v2-ai-card-digest.md`, the writing box `dashboard-v2-ai-card-box.md` and `dashboard-v2-ai-card-ask.md`, the agent note `dashboard-v2-ai-card-claude-off.md`, the foot `dashboard-v2-ai-card-foot.md`.

## Which proposals are counted?
- Agent questions sit above them: `workspace/poll-agent-question-reach.md`.
- Record changes `ws_ai_changes` pending with `requested_by` the person (only they apply them, `ws_change_apply_check()`), in a channel they may post in, or on a task they still see; task drafts `ws_ai_drafts` pending from the person's own `ws_ai_requests`, in a channel they may post in. Any agent's, not only Claude's.
- A job's change that the box gives others to decide, or that the person approved already, is left out (`ws_assist_decide_mine()`, #24000); GET /workspace/my-day does the same. A job that names the person to decide is counted too, until they gave their own approval (`workspace/workspace-flows-assist-deciders-told.md`).
- None waiting (Claude ready): one line, no heading (DD3).
- Chips "Task: …" / "Change: …" (a change's reason, else "Update/New/Delete <kind>"), newest four, cut to 60 characters, each opening its card (`workspace.php?channel=&message=`, or `workspace_tasks.php?task=`). The title carries the full count, "n more in the Workspace" below.

## What is decided but not built yet?
- Owner (2027-01-01): the card is drawn again for every assistant of a site, not Claude alone (`workflow/decisions-made-product-500.md`). Drawing: `dashboard-v2-ai-card-drawing.md`; plan `plans/assistant-card-redraw.md`, steps ASC1-ASC3. This file says what stands until a step lands.
