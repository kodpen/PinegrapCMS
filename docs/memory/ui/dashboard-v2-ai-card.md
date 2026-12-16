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
- None waiting (Claude ready): one line, no heading (DD3).
- Chips "Task: …" / "Change: …" (a change's reason, else "Update/New/Delete <kind>"), newest four, cut to 60 characters, each opening its card (`workspace.php?channel=&message=`, or `workspace_tasks.php?task=`). The title carries the full count, "n more in the Workspace" below.

## How is a job given?
- The box posts `<@app:N> text` with the Workspace's own `ws_send` (api.php checks channel, person, Claude's per-person limit), then `ws_claude_kick`. Nothing in the card writes.
- Channel: the one the person last asked Claude in, else the oldest public unarchived channel; only where they may post and `ws_claude_channel_allowed()`. None: a line saying a channel manager can allow Claude. The note names the channel; after sending, "Sent to #x" with an Open link to the message.

## What is "Ask the assistant"?
- Owner (2026-12-14, `workflow/decisions-made-product-234.md`): the card keeps its digest; its field opens the docked panel with the person's one talk. Plan `assistant-talk` AT12 replaced the box "Chat with an assistant" (a talk in a channel others read, its picker, its channel note, the browser's kept ids).
- Under the job box (while Claude is off: under the proposals), a ruled section: the field "Ask the assistant" and a round Send. Send posts api.php `assistant_talk_send` with `place: "dashboard"` (`pg_assistant_panel_place()`), so the line's place line reads "Dashboard", then opens the column on it (`window.pgAssistantPanel.open(from, true)`, `ui/assistant-panel.md`). The answer is read there, never in the card.
- Under the field: the talk's newest line, "Pinegrap AI · 15:24 · This week has…" ("You" for the person's own), its words cut to 80 characters (`PG_DASHBOARD_V2_AI_TALK_LINE`), and "Open the talk", which opens the column. No talk yet: neither.
- `pg_dashboard_v2_ai_talk()` gathers (`ws_talk_find()`, `ws_talk_last_line()`), `pg_dashboard_v2_ai_talk_data()` builds (pure), with the card's own load; the card polls nothing.
- Drawn only where the talk opens: after the talk's schema step, the assistant the column opens on (`pg_assistant_panel_pick()`: Pinegrap AI, else Claude) switched on, and `ws_talk_open_refusal()` empty, so not for a person whose "May use assistants" is off. Registry agents and MCP aliases are not asked from it.
- The digest's "Ask about it" puts "About today's digest:" (or yesterday's) in the field and focuses it: `dashboard-v2-ai-card-digest.md`.

## Where is the daily digest?
- The card's first part, connected or not: `dashboard-v2-ai-card-digest.md`.
