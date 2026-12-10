---
name: dashboard-v2-ai-card-digest
description: The daily digest on the dashboard's Assistant card (DD3): its states, rows that open their record, Ask about it and Open it, Pinegrap AI's picture beside it, the off line for an administrator
---

## Where is it on the card?
- First part of the Assistant card (`includes/dashboard/v2/cards/ai.php`, `digest()` in `assets/js/pg_dash_cards_assistant.js`), under the notice while Claude is off. Plan `assistant-daily-digest` step DD3, owner 2026-12-10 (`workflow/decisions-made-product-201.md`). It replaced Claude's three-line "Daily summary" bubble.
- Read by `pg_dashboard_v2_ai_digest()`: the row of `ws_digest_config()`, the newest marked `ws_ai_requests` row of the writer (`ws_ai_agent_where('ai')` or `ws_claude_only()`) in the digest's channel today, and yesterday's when today's is not written. Shown only to who reads the channel.

## Which states does it have? (`pg_dashboard_v2_ai_digest_data()`)
- Written: head line "Today's digest · 08:00 · Pinegrap AI" (or Claude), the message's lines as rows (at most 8, cut at 160 characters), then two quiet small buttons "Ask about it" and "Open it" (the message).
- A row opens the first record its tags name that the reader may open (`ws_refs_resolve()`; a person, department, application, channel or message is no record), else the message (`pg_dashboard_v2_ai_digest_rows()`).
- Before the hour "Today's digest comes at 08:00."; past it and not answered "Today's digest is being written."; both with yesterday's rows under "Yesterday".
- Failed: "Today's digest could not be written." and the request's `error` (DD2 keeps it there, never in the channel).
- Off: an administrator (role 0, who may change the row) sees "Daily digest is off." and the link "Turn it on" to Site Settings › Assistants and agents › Daily digest; anybody else sees nothing. This line alone does not turn the not-connected pitch into the notice; a written digest does.

## What does "Ask about it" do?
- The chat box starts a talk whose root is the digest message: the next line replies to it with the writer's tag, so the answer comes in the digest's thread. The option (writer, digest channel) is added to the chat's options when missing (`pg_dashboard_v2_ai_chat_with()`); offered only where the person may post and the writer may be asked.
- Kept in the browser only once a line is sent (`dashboard-v2-ai-chat-keep.md`).

## Which picture is beside it?
- Pinegrap AI writes it: `assets/images/pinegrap-ai.svg` (animated) as an `img` at 2rem, `alt=""`, shown as it is, no gradient or tile (`.pg-dash-ai-picture`; plan `pinegrap-ai-icon` step PA2). Claude writes it: the round gradient avatar with `bi-stars` stays, so its rule stays in `pg_dash.src.css`.

## What else did the step change on the card?
- An agent question chip keeps 200 characters (`PG_DASHBOARD_V2_AI_QUESTION_TEXT`), so the chip's two-line clamp shows two lines before the ellipsis; proposal chips keep their 60.
- No proposal waiting: the one line "Nothing is waiting for your approval.", no heading counting none.

## Tests
- `tests/dashboard_v2_ai_test.php`: rows, states, the chat option, the drawn digest in Node.
