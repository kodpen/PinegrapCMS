---
name: dashboard-v2-ai-card
description: New dashboard Assistant card (cards/ai.php, pg_dash_cards_assistant.js): connected or not, proposals, giving Claude a job through ws_send, the chat box; the daily summary
---

## Where is it?
- `includes/dashboard/v2/cards/ai.php`; renderer `pgDash.renderers.ai` in `assets/js/pg_dash_cards_assistant.js` (bundle `pg_dash.min.js`); styles in the "Assistant card" section of `pg_dash.src.css`. Tests: `tests/dashboard_v2_ai_test.php`. Gate `workspace` (`pg_dashboard_workspace_rights()`).
- Chat and job field: `pg_ask_talk.js`, `fn/panel_ask.php`. The card and the top bar's Ask the assistant drawer are one talk under one browser key (`panel-ask-drawer.md`); only the drawer has chips and the first-question sentence.

## When is it "connected"?
- `ws_claude_schema_ready()` and `ws_claude_ready()` (switched on, application, routine URL and token, API on): header chip "Claude · connected". Otherwise "Claude · not connected".

## What does the card show while Claude is off?
- The notice, the pitch and the agent note: `dashboard-v2-ai-card-claude-off.md`.
- Agent note as built (architect, 2026-11-20; lines under 110 characters): "An agent is an application with its own key. It answers under its own name in the channels it is added to." / "A channel takes an agent from its menu, Agents in this channel. A channel for agents shows what each does."

## Which proposals are counted?
- Agent questions sit above them: `workspace/poll-agent-question-reach.md`.
- Record changes `ws_ai_changes` pending with `requested_by` the person (only they apply them, `ws_change_apply_check()`), in a channel they may post in, or on a task they still see; task drafts `ws_ai_drafts` pending from the person's own `ws_ai_requests`, in a channel they may post in. Any agent's, not only Claude's.
- None waiting (Claude ready): one line, no heading (DD3).
- Chips "Task: …" / "Change: …" (a change's reason, else "Update/New/Delete <kind>"), newest four, cut to 60 characters, each opening its card (`workspace.php?channel=&message=`, or `workspace_tasks.php?task=`). The title carries the full count, "n more in the Workspace" below.

## How is a job given?
- The box posts `<@app:N> text` with the Workspace's own `ws_send` (api.php checks channel, person, Claude's per-person limit), then `ws_claude_kick`. Nothing in the card writes.
- Channel: the one the person last asked Claude in, else the oldest public unarchived channel; only where they may post and `ws_claude_channel_allowed()`. None: a line saying a channel manager can allow Claude. The note names the channel; after sending, "Sent to #x" with an Open link to the message.

## How does the chat box work?
- #8575: under the job box, "Chat with an assistant": no list, store or tool of its own.
- Who: the `ws_assistants()` entries a message can ask (`pg_dashboard_v2_ai_chat_askable()`): Claude and Pinegrap AI by tag and channel switch, an MCP alias `@alias` where Pinegrap AI may be asked, a registry agent `<@app:N>` where the channel allows. Several: a picker "name · #channel".
- Where: per assistant the first channel of `pg_dashboard_v2_ai_channels()` (last asked any assistant in, then the oldest public; unarchived, may post) where it may be asked. The note, 8 px under the field (`.pg-dash-ai-chat-form + .pg-dash-ai-status`, #8625), says everybody who reads the channel sees the talk.
- How: the first line is a new message `<tag> text` through `ws_send`, the next reply to it (`parent_id`), each tagged; then the kick the answer names (`claude`, `ai`, `agent`). Text limit `pg_dashboard_v2_ai_chat_max()`: 2000, or `WS_MESSAGE_MAX` less the tag.
- Answers: `ws_sync` (`since_id`, `panel`) every 8 s for 10 minutes after the last line; a reply to the chain joins it, as plain text (DOMParser) with an Open link, only what the person may read. Then "No answer yet…".
- After a reload: `dashboard-v2-ai-chat-keep.md`. Claude off: the other assistants are offered.

## Where is the daily digest?
- The card's first part, connected or not: `dashboard-v2-ai-card-digest.md`.
