---
name: dashboard-v2-ai-card-digest
description: The daily digest on the dashboard's Assistant card (DD3): its states in words, where a line opens, Ask about it and Open it, Pinegrap AI's picture, who sees what
---

## Where is it drawn?
- First on the Assistant card, whether Claude is connected or not: `pg_dashboard_v2_ai_digest()` gathers, `pg_dashboard_v2_ai_digest_data()` (pure) builds, `digest()` in `assets/js/pg_dash_cards_assistant.js` draws. Data key `digest` (the old `summary` key and `pg_dashboard_v2_ai_summary()` are gone).
- Why: plan `assistant-daily-digest` step DD3 (owner 2026-12-10, `workflow/decisions-made-product-201.md`).

## What does it show?
- As its writer's message: head line "Today's digest · 08:00 · Pinegrap AI", then the lines (at most 8) as rows. A line opens the first record it tags that the reader may open, else the message.
- Before the hour: "Today's digest comes at 08:00."; past it with no answer yet: "Today's digest is being written."; failed or cancelled: "Today's digest could not be written." and the request's `error`; the writer not ready (`ws_digest_writers()`, nothing is queued): "Pinegrap AI is not ready, so no digest is written." in the failure's tone. These show yesterday's lines (an answered request since yesterday's midnight) under "Yesterday".
- Answered with no lines (Claude's `no_answer`, or the message deleted): "Today's digest has no lines to show.", no yesterday. Before the bug hunt of 2026-12-11 both this and the writer not ready read "being written" all day.
- Left: after the channel is changed on a day the digest was written, the new channel's card reads "being written" until midnight, as `ws_digest_ai_queue()` asks once a day in any channel.
- Under shown lines: the quiet buttons "Ask about it" and "Open it" (the message whose lines are shown).
- Off: an administrator (role 0) sees "Daily digest is off." and "Turn it on" (`pg_settings_link('workspace_assistants', 'pgset-ws-digest')`); others nothing. On but in a channel the person does not read: nothing.
- Read from `ws_ai_requests` with the mark (`WS_CLAUDE_SUMMARY_MARK`), the writer's agent and the digest's channel, made since midnight.

## How does Ask about it work?
- Offered when the chat box has an option for the writer and the writer may be asked in the digest's channel where the person may post. It puts the chat box on a talk whose root is the digest's message: the next line is posted with `parent_id` = the digest, to the writer's tag, and answers in that thread show in the box. A reload keeps it (`dashboard-v2-ai-chat-keep.md`); the digest's own message is not drawn as a line. Picking another assistant or New chat leaves it.

## Which picture speaks?
- Pinegrap AI: `assets/images/pinegrap-ai.svg` (animated) as it is, 2rem, `.pg-dash-ai-picture`, no gradient or tile behind it (plan `pinegrap-ai-icon` PA2). Claude keeps the gradient circle `.pg-dash-ai-avatar` with `bi-stars`, so that rule stays.

## What did the step change beside it?
- Claude not connected with a written digest: the notice, not the pitch, and its text "No jobs for Claude until it is connected." The off line alone keeps the pitch.
- An agent question chip is cut at 140 characters (`PG_DASHBOARD_V2_AI_QUESTION_TEXT`), so its two-line clamp shows two lines.

## Tests
- `tests/dashboard_v2_ai_test.php`: the states, Ask about it, the card off with a digest, the drawn order.
