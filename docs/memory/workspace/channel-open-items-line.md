---
name: channel-open-items-line
description: A channel's open items on the "Waiting for you" chip (OI1 #9783) and on GET /workspace/channels/{id} (OI2 #9827): open polls, agent questions (only for those asked), the running check-in, approvals
---

## Where are the open items shown?
- On the "Waiting for you" chip of the channel bar and in its part of the panel (`barOpenItems()`, `workspace-channel-bar.md`): a row an item with its kind (Poll, Agent question, Check-in, Approval request), its short text and Go (`jumpTo(message_id, true)`).
- An item asked of the reader by name carries a "Waiting for you" pill and comes first; the chip and the part are amber while there is one. No item, or an earlier version of the conversation open: no chip.

## Where does the list come from?
- `ws_channel_open_items($viewer, $channel)` (`includes/workspace/open_items.php`), in `ws_channel_open`'s answer as `open_items`, in `ws_sync` when a message came or changed (a vote, answer, decision or close) and on the periodic `counts` look. The screen redraws only on a change.
- Polls (`ws_polls`, `agent_question` = 1 is an agent question) not closed, not taken back, not past `closes_at`; approvals (`ws_approvals`) not closed nor past `closes_at`; the channel's newest check-in while it runs. Only the current conversation (above `ws_channel_floor()`), no deleted message, none the reader hid for themselves (`ws_message_hidden_ids()`). Guests get nothing.
- An agent question is listed only for the people it asks (`ws_open_items_poll_listed()`): those it mentions, else the channel's owners. Others do not see it on the line or in the count; its message stays readable. Polls and approvals are listed for all.
- Each: `kind` (poll, question, checkin, approval), `message_id`, `text` (one line, 120 characters), `mine`. Order and bound (10, `WS_OPEN_ITEMS_MAX`): `ws_open_items_order()`; `tests/workspace_open_items_test.php`.

## When is an item the reader's own?
- `ws_waits_for_person($kind, $asked, $can_answer)` (`approvals.php`, which the dashboard loads too), the one rule of the channel's list and of Today's reads (`ws_agent_questions_for()`, `ws_approvals_waiting()`): an agent question that asks them, an approval with their `ws_approval_people` row pending, where they may write.
- A poll and a check-in are asked of the whole channel: listed, never `mine`. Until #21301 the chip counted both, and said 3 where Today said 2.

## What does the API give?
- `GET /workspace/channels/{id}` (and its MCP tool) carries `open_items` (kind, message_id, text, mine) from the same `ws_channel_open_items()`, read as the key's owner after `ws_api_channel_or_404()` (OI2 #9827, `api/workspace-channel-reads-api.md`).
- `mine` follows the caller (`ws_api_open_items_caller()`, `ws_open_items_for_caller()`): a devices session or OAuth connection keeps the person's marks; an application key marks only an approval that asked its own agent (`agent:<id>`, `claude` in `ws_approval_agents`) and still waits; a key with no agent none.
- Pure rule: `ws_api_open_items_caller_of($device, $claude, $agent)`; any device row (devices session or OAuth connection) answers null, the person's marks. #9857 fixed `mine: false` on every item for a connection.

## When is a check-in running?
- A check-in has no close. It counts while it is the channel's newest, under 7 days old (`WS_OPEN_ITEMS_CHECKIN_DAYS`), and a member not `gone` (`ws_people()`, the card's "waiting") and not on leave today (`mail-away-stand-in-told.md`) has not answered (`ws_open_items_checkin_waiting()`, `_running()`).

## Why?
- Owner (2026-11-15, channel 25 message 5143): open items scrolled out of sight were missed; the top of the channel names them and goes to them. His look: poll 52 (`workflow/decisions-made-workspace-34.md`).
- Owner and architect (2026-12-18): a question asked of one person showed on every member's line; now only on the asked people's, as the bell, Today and the Assistant card.
