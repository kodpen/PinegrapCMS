---
name: channel-open-items-line
description: The open items line under a channel's pin (OI1 #9783) and on GET /workspace/channels/{id} (OI2 #9827): open polls, agent questions (only for those asked), the running check-in, approvals
---

## What does the line show?
- Under the pinned line in `.ws-strip` (`drawCenter()`), `drawOpenItems()` (workspace.js) draws one line when the channel has open items: the first one's kind (Poll, Agent question, Check-in, Approval request), its short text and Go (`jumpTo(message_id, true)`), as a click on the text.
- More than one: a button with the count (`.ws-open-count`) opens the list in the panel's context menu (`ctxMenu()`), one row per item, each going to its own message.
- An item waiting for the reader's own answer carries a "Waiting for you" pill and the amber icon tile (teal otherwise); such items come first. No item, or an earlier version of the conversation open: no line.
- Phone: beside the catch-up line or the pin it keeps only the count button (one item too); alone it keeps its text, Go its icon.

## Where does the list come from?
- `ws_channel_open_items($viewer, $channel)` (`includes/workspace/open_items.php`), in `ws_channel_open`'s answer as `open_items`, in `ws_sync` when a message came or changed (a vote, answer, decision or close) and on the periodic `counts` look. The screen redraws only on a change.
- Polls (`ws_polls`, `agent_question` = 1 is an agent question) not closed, not taken back, not past `closes_at`; approvals (`ws_approvals`) not closed nor past `closes_at`; the channel's newest check-in while it runs. Only the current conversation (above `ws_channel_floor()`), no deleted message, none the reader hid for themselves (`ws_message_hidden_ids()`). Guests get nothing.
- An agent question is listed only for the people it asks (`ws_open_items_poll_listed()`): those it mentions, else the channel's owners. Others do not see it on the line or in the count; its message stays readable. Polls and approvals are listed for all.
- Each: `kind` (poll, question, checkin, approval), `message_id`, `text` (one line, 120 characters), `mine`. Order and bound (10, `WS_OPEN_ITEMS_MAX`): `ws_open_items_order()`; `tests/workspace_open_items_test.php`.

## When is an item the reader's own?
- Poll: the reader may write in the channel and has not voted. Agent question: they may write too (a listed question already asks them); `ws_open_items_poll_mine()`. Approval: their `ws_approval_people` row is pending. Check-in: they are a member and have not answered.

## What does the API give?
- `GET /workspace/channels/{id}` (and its MCP tool) carries `open_items` (kind, message_id, text, mine) from the same `ws_channel_open_items()`, read as the key's owner after `ws_api_channel_or_404()` (OI2 #9827, `api/workspace-channel-reads-api.md`).
- `mine` follows the caller (`ws_api_open_items_caller()`, `ws_open_items_for_caller()`): a devices session or OAuth connection keeps the person's marks; an application key marks only an approval that asked its own agent (`agent:<id>`, `claude` in `ws_approval_agents`) and still waits; a key with no agent none.
- Pure rule: `ws_api_open_items_caller_of($device, $claude, $agent)`; any device row (devices session or OAuth connection) answers null, the person's marks. #9857 fixed `mine: false` on every item for a connection.

## When is a check-in running?
- A check-in has no close. It counts while it is the channel's newest, under 7 days old (`WS_OPEN_ITEMS_CHECKIN_DAYS`), and a member not `gone` (`ws_people()`, the card's "waiting") has not answered (`ws_open_items_checkin_waiting()`, `_running()`).

## Why?
- Owner (2026-11-15, channel 25 message 5143): open items scrolled out of sight were missed; the top of the channel names them and goes to them. His look: poll 52 (`workflow/decisions-made-workspace-34.md`). Plan channel-open-items (OI1, OI2), closed with #9827.
- Owner and architect (2026-12-18): a question asked of one person showed on every member's line; now only on the asked people's, as the bell, Today and the Assistant card.
