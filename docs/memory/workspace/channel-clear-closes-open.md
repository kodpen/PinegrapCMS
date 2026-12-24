---
name: channel-clear-closes-open
description: Clear the conversation closes what its messages had started (approvals, polls, agent questions, read receipts); how many is said before the press; leftovers of earlier clears
---

## What does clearing a conversation close?
- Architect (2026-12-24): clearing closes what it covers, by the same path as deleting each message. Before (PR #19789) an approval request stayed open in the records, a flow box waiting for it waited for ever and the asker heard nothing.
- Approval requests: withdrawn through `ws_approval_settle()` in the name of whoever cleared (`ws_cleared_approvals_close()`, eras.php). Each writes its line under the clear's own and tells its people once; a flow's approval box goes on by its withdrawn arrow, or fails where it has none, at the next scheduled tick (`ws_events_process()`).
- Polls: closed with their votes kept and no result line, which would open the new conversation with the old one's poll (`ws_polls_freeze()`).
- An agent's question: withdrawn, not closed, since a closed one reads as answered; its unread bell lines are read.
- Read receipts and requests to agents were closed by a clear before (`ws_acks_freeze()`, `ws_agent_requests_freeze()`).

## What does deleting a message take away that a clear leaves?
- Its words, files, previews, mentions' inbox lines, highlights and discussion: a clear keeps the messages as a version that can be read, so nothing of their content goes. A discussion started from a cleared message is a channel of its own.

## Where is the number of open requests said?
- `ws_channel_clear_open()` counts by query; `ws_channel_clear_closes_text()` (pure) makes the sentence. The confirmation reads the channel again (`ws_channel_get`, `clear_closes`, only for whoever may clear) and shows it over the name field; nothing open, no sentence.
- The API's clear and its dry run answer `closes` (0 for a rename). Requests to agents are not in the count.

## What if there are very many, or an earlier clear left some open?
- One clear withdraws 50 requests (`WS_CLEAR_APPROVALS`), since each tells people. The rest, and those a clear before PR #19789 left, close with the channel's next readings (`ws_approvals_autoclose()`, 10) and the scheduled run (`ws_approvals_run()`, 20; `ws_approvals_due()` knows them).
- Polls an earlier clear left open close at the channel's next clear only; nobody can vote in them and no list shows them.

## Does an assistant's talk do the same?
- Yes: New conversation (`ws_talk_new()`) is the same clear, so a question the assistant had asked there is taken back.

Tests: `tests/workspace_channel_clear_closes_test.php` (eras.php on SQLite). A new reader of `ws_channels` is listed in `tests/workspace_mail_room_hidden_test.php`.
