---
name: channel-discussions-read-together
description: Opening a channel with discussions, and the API's lists of messages and discussions, read the discussions together: what is read ahead, which rules still decide, the counts, the test
---

## What is read together? (PR #21048)
- `ws_threads_present()` (`threads.php`) draws a list of discussions; `ws_threads_read()` reads its rows ahead: the channels they are about, the people, the message counts, the agents that reach them, the agent Follow again brings back. Used by `ws_threads_map()` (the rows under the messages) and `ws_api_threads_list()`.
- `ws_thread_present()` is a list of one: the same code. Before, each discussion took about 20 queries, so a channel with 45 of them took over a thousand to open.
- A new field of the discussion row is read in `ws_threads_read()` for all rows, never in `ws_thread_present()`: `tests/workspace_channel_discussions_read_together_test.php` counts the queries with 19 and with 95 discussions.

## Who decides what a reader sees?
- The one-row rules, answered from the rows read ahead: `ws_can_read_channel()`, `ws_can_post_channel()` (Join), `ws_agent_reach_merge()`. No list has a rule of its own. The test lays each discussion against its rules asked one at a time, for six kinds of reader.
- `ws_threads_map()` does not ask who may read: its caller has read the channel. The API's list asks `ws_can_read_channel()` for each.
- `ws_channels_hold()` and `ws_threads_hold()` keep rows for the request: only where it changes no channel (the API's GET). The panel's open writes, so it does not use them.
- A row read ahead is kept under the key its reader builds: `ws_person_key()` in the membership rows, `ws_thread_row_key()` in the discussion rows. A key written out by hand is never found and brings the queries of each discussion back.

## What does `words` do in `ws_message_payloads()`?
- Only the text, its writer and its highlights; no card, file, reaction or discussion under the message is read. For callers that draw no more: `ws_thread_about()` (the message at the head of a discussion's panel) and the highlights of the API's messages, which built the discussions a second time.
- `ws_thread_about()` answers with id, channel_id, deleted, sender, time, html and the file's name: all the panel's script reads.

## What does it cost now?
Sandbox (MariaDB 10.11), queries before → after:

| Request | 1 discussion | 50 | 500 |
|---|---|---|---|
| Channel opened, administrator | 174 → 159 | 772 → 177 | 797 → 178 |
| Channel opened, role 3 | 169 → 154 | 832 → 170 | 852 → 170 |
| API, messages (up to 200) | 144 → 73 | 1,234 → 101 | 4,527 → 148 |
| API, discussions (up to 100) | 58 → 42 | 598 → 43 | 1,402 → 44 |

- The panel opens with the newest messages alone, so 500 costs it as 50 does.
- The message counts are one `UNION ALL` for each 50 discussions; why not a `GROUP BY`: that leaves `idx_channel` when one discussion holds very many messages.

## What is left?
- `ws_ai_requests` has no index on `channel_id`: the latest request of the discussions is one scan of the table a request, where it was one a discussion. An index `(channel_id, id)` would end it; it is a schema change.
