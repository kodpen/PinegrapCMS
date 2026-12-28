---
name: flow-message-brake
description: The brake of twenty messages a minute is for what a person types; what a flow, a scheduled action or a clock writes in their name neither meets it nor counts in it (#21087); which brakes hold a flow
---

## Whom does "You are sending messages too quickly" stop?
- A person who writes by hand: twenty messages in the last minute over all channels (`WS_MESSAGES_A_MINUTE`, `ws_rate_limited()`, `messages.php`). Applying a channel template by hand counts with the same `ws_messages_typed_lately()`.
- Not what nobody typed: the option `unattended` of `ws_message_send()` skips the check and marks the row, and the count leaves marked rows out. A person's own scheduled message still waits a minute after twenty typed ones, never for a flow's.
- Before (#21087): a For each over 50 items wrote 20 messages, lost 30 and the run said "done"; its owner could type nothing for that minute.

## Where is it kept that nobody typed a message?
- `ws_messages.asked_place` holds either the place a talk was asked from or the word `unattended` (`WS_MESSAGE_UNATTENDED`), with the flow behind it when a flow's box wrote the message: `unattended:<flow id>` (`ws_message_unattended_tag()`). Ask for it by its beginning, never for the whole value. `ws_talk_place_parse()` knows no such place, so no screen shows it. A discussion's copy in its channel carries it too.
- The run could not answer: a box keeps `message_id` inside its JSON result, and a scheduled run only its first message.

## Which writers say it?
- Post a message, Send a summary, Check-in, Ask for approval, a change's decision, Ask an agent, a box that asks its owner first, the channel a form's customer gets (its template's messages), a repeated task's card, the result of an approval request or a poll.
- A new writer with nobody typing passes `'unattended' => true` in code; a request never may (`tests/workspace_message_brake_test.php`).
- An MCP agent's answer in its asker's name still counts as typed.

## What holds a flow then?
- 1,200 channel messages an hour a flow: the run stops whole (`flow-message-ceiling.md`).
- Tried on a sandbox: 50 items a For each, 200 boxes a run, 60 starts an hour for one flow, 8 runs in a chain, no flow starts itself. No event starts a flow for a message of the team; a mention starts one only from the writing box. (confirmed 1, 2026-12-25)
- Read in code: 500 open runs a flow; an agent its own limit of wakes an hour that no person caused (30 unless typed otherwise, [[agent-hourly-limit]]), depth 6; 5 waiting requests a person for Pinegrap AI and Claude, 3 for an MCP agent.

## What do 50 messages in a run cost their readers?
- As much as 50 typed ones: a person tagged in each gets 50 lines either way; 1,601 queries against 1,659, as the brake's count is not asked.

## What does the brake's count cost?
- The same however old the Workspace is: `ws_messages_floor()` goes back from the newest id until it meets rows older than the minute, and the count reads what stands above it by the primary key. `ws_messages` has no key on the sender or the time.
- Measured on 500,000 rows (MariaDB 10.11): 0.6 ms, before 282 ms and the whole table; 5.8 ms while 5,000 messages come in one minute. (confirmed 1, 2026-12-26)
- Rows written with an older time (a chat talk moved into direct messages, `direct_move.php`) may end the look early: for that minute the count may be short.

Related: docs/memory/workspace/workspace-file-groups-limits.md, docs/memory/workspace/agent-wake-waits.md
