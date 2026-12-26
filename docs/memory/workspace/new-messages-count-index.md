---
name: new-messages-count-index
description: Why the whole count of a Workspace channel's new messages stays slow at 100,000 unread, the covering index on ws_messages that was measured and refused, and what to do if it is slow on a real site
---

## Where does the time go?
- Finding (2026-12-26, sandbox, MariaDB 10.11): the grouped read of `ws_channel_new_since()` (`includes/workspace/briefing.php`) takes 141 ms for a reader with 100,000 unread messages. The time is the row fetched for each message through `idx_channel`.
- No other wording of the query helps: without the hidden-message part 136 ms, without the file-group part 141 ms, with `NOT IN` 146 ms.
- The same count makes Today (267 ms, 39 with nothing unread), the API's channel list and sync (137, 23) and the recap mail (180 a person).

## What would a covering index give?
- Finding (2026-12-26): `ws_messages (channel_id, id, deleted_at, kind, sender_kind, sender_id, file_group)` with 100,000 unread: the query 141 to 65 ms, opening the channel 183 to 96, Today 267 to 134, the API's list and sync 137 to about 61. Same answers.
- A reader with little unread gains next to nothing.
- Cost: 4.5 MB per 100,000 messages, and 20,000 inserted rows take about 220 ms instead of 205 (7%).

## Is the index added?
- No. Architect (2026-12-26): not on its own and not inside another step. Every site would pay for each message written, for one reader in a case few sites meet.

## What if this read is slow on a real site?
- Bound it: read the newest unread messages of a channel and end the count in "N+". That needs no schema.
- Only on a measurement from a site that calls for it.
