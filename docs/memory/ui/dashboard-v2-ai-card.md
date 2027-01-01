---
name: dashboard-v2-ai-card
description: Dashboard Assistant card (cards/ai.php, pg_dash_cards_assistant.js): Claude connected or not, proposals, a job for Claude, the field "Ask the assistant" opening the docked panel
---

## Where is it?
- `includes/dashboard/v2/cards/ai.php`; renderer `pgDash.renderers.ai` in `assets/js/pg_dash_cards_assistant.js` (bundle `pg_dash.min.js`); styles in the "Assistant card" section of `pg_dash.src.css`. Tests: `tests/dashboard_v2_ai_test.php`. Gate `workspace` (`pg_dashboard_workspace_rights()`).
- The job box's field and send: `jobBox()`, `post()` of `pg_dash_cards_assistant.js` (`pg-input`, `pg-icon-button-fill`); its channel: `pg_dashboard_v2_ai_channels()` of `cards/ai.php`.

## When is it "connected"?
- `ws_claude_schema_ready()` and `ws_claude_ready()` (switched on, application, routine URL and token, API on): header chip "Claude · connected". Otherwise "Claude · not connected".

## What does the card show while Claude is off?
- The notice, the pitch and the agent note: `dashboard-v2-ai-card-claude-off.md`.

## Which proposals are counted?
- Agent questions sit above them: `workspace/poll-agent-question-reach.md`.
- Record changes `ws_ai_changes` pending with `requested_by` the person (only they apply them, `ws_change_apply_check()`), in a channel they may post in, or on a task they still see; task drafts `ws_ai_drafts` pending from the person's own `ws_ai_requests`, in a channel they may post in. Any agent's, not only Claude's.
- A job's change that the box gives others to decide, or that the person approved already, is left out (`ws_assist_decide_mine()`, #24000); GET /workspace/my-day does the same. A job that names the person to decide is counted too, until they gave their own approval (`workspace/workspace-flows-assist-deciders-told.md`).
- None waiting (Claude ready): one line, no heading (DD3).
- Chips "Task: …" / "Change: …" (a change's reason, else "Update/New/Delete <kind>"), newest four, cut to 60 characters, each opening its card (`workspace.php?channel=&message=`, or `workspace_tasks.php?task=`). The title carries the full count, "n more in the Workspace" below.

## How is a job given?
- The box posts `<@app:N> text` with the Workspace's own `ws_send` (api.php checks channel, person, Claude's per-person limit), then `ws_claude_kick`. Nothing in the card writes.
- Channel: the one the person last asked Claude in, else the oldest public unarchived channel; only where they may post and `ws_claude_channel_allowed()`. None: a line saying a channel manager can allow Claude. The note names the channel; after sending, "Sent to #x" with an Open link to the message.

## What is "Ask the assistant"?
- The field under the job box that writes into the person's talk and opens the docked column: `dashboard-v2-ai-card-ask.md`.

## Where is the daily digest?
- The card's first part, connected or not: `dashboard-v2-ai-card-digest.md`.

## What is decided but not built yet?
- Owner (2027-01-01): the card is drawn again for every assistant of a site, not Claude alone (`workflow/decisions-made-product-500.md`). Drawing: `dashboard-v2-ai-card-drawing.md`; plan `plans/assistant-card-redraw.md`, steps ASC1-ASC3. This file says what stands until a step lands.
