---
name: channel-open-reads
description: How opening a Workspace channel, the unread counts, "has more", the planning board and the Team settings are read with few queries, which unread count is capped and which is whole
---

## Which unread counts stop at 100, and which are whole?
- `ws_channels_for($viewer, $archived, WS_SIDE_UNREAD_CAP)` stops at 100 a channel: the Workspace list, its live look (`ws_sync`), `ws_bootstrap`, `ws_channels`, moving or removing a group. The screen draws "99+" past 99.
- Callers that show no count ask for the cap as well (calendar, search box, record references, repository links, agent setup, a Data table's channels): it only makes the count cheap.
- Whole: the API (`GET /workspace/channels`, `/workspace/sync`), Today and the recap mail.
- A caller that needs the ids alone takes `ws_channel_ids_for($viewer)`, which counts nothing (`ws_flow_task_field_lists()`). Its WHERE is written out beside the one of `ws_channels_for()`, as `workspace_mail_room_hidden_test.php` reads the kinds in each query: change both.

## How does a page know that older messages are there?
- `ws_messages_has_older($channel_id, $first_id)`: `LIMIT 1`, never a count, and never before the start of the conversation there is now (`ws_channel_floor()`).

## What is read once when a channel opens?
- The channel's row: `ws_channel_hold()` keeps it. Call it only after the request's last write to the channel, as a held row is not read again.
- The new messages: `ws_channel_new_since()` gives its `rows`, and `ws_recap_channel()` takes them as `$counted`. When the read mark is before the channel's start it reads again, as those rows hold more than was missed.
- The people of the head (members, owner, who wrote the summary, who it names): one `ws_people()` in `ws_channel_detail()`.
- How many people are in it: the greeting (`ws_channel_briefing()`) counts them on a first visit alone, as only the welcome says it.
- The channel's agents: one `ws_agent_reach_rows()`, handed to the @ picker and to "Ask for approval".
- The people mentioned outside the channel: `ws_message_mentions_inside()` reads the memberships of a page's mentions together.
- The settings texts: `pg_config_text_ahead($names)` fills what `pg_config_text()` answers from.

## Which lists replace one query a person?
- `ws_capacities_ahead($ids)` before `ws_capacity()`, `ws_users_department_ids($ids)` for `ws_user_department_ids()` (`ws_board()`), and the people taken out in `ws_settings_candidates()`.
- Facts of the asked people only: no right is read from them.

## What did it give?
- PR #21082, sandbox with OPcache, MariaDB, 46 channels, 45 people. A channel with 100,000 unread messages: 258 to 137 ms, 134 to 124 queries. A small one: 167 to 145 queries, about the same time (27 ms).
- `ws_sync` 96 to 18 ms, `ws_bootstrap` 102 to 24 ms, older messages 31 to 15 ms, the Flows screen 171 to 85 ms.
- Planning board 124 to 36 queries, Team settings 125 to 77.
- Left: the one grouped read of all new messages (`ws_channel_new_since()`), about 110 ms of the 137: the greeting says the whole number. The time is the row fetched for each message through `idx_channel`; the part for hidden messages and for file groups costs under 5 ms, so no other wording of the query helps.
- The same read makes the whole counts of Today (267 ms, 39 with nothing unread), the API's channel list and sync (137, 23) and the recap mail (180 a person).
- The recap mail (`ws_recap_person()`) takes the list with a cap of 1, only to know its channels, and counts them in one grouped read (`ws_recap_unread()`) that also says who wrote: 47 queries where the list's count and one read a channel took 54, 268 ms before.
