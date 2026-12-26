---
name: workspace-list-query-count
description: The Workspace list and the live look (ws_sync, every 4 s) read discussions and direct messages together: 305 queries to 63, the rule each read keeps, why the unread count is a UNION ALL
---

## Which reads does the list make together?
- `ws_threads_for()` (`threads.php`): the channels the discussions are about (`ws_channels_by_ids()`), the reader's memberships of them (`ws_channels_can_read_ahead()`) and the unread counts (`ws_threads_unread()`). Four queries however many discussions.
- `ws_directs_for()` (`direct.php`): who is of the team (`ws_members_among()`), beside the reads of the people and the disabled accounts, which were by list already.
- A new field of a row is read for all rows at once: `tests/workspace_list_reads_together_test.php` counts the queries with 1 and with 45 rows.

## Who decides what a reader sees?
- The same rules as for one row: `ws_can_read_channel()` for each parent channel, answered from the rows read ahead, and `ws_rights_is_member()`, which `ws_rights()` and `ws_members_among()` both ask. No list has a rule of its own.
- `ws_channels_can_read_ahead()` reads ahead the kinds a membership opens: private, guest, mailbox.
- The test lays the list against the rules asked one row at a time, for an administrator, one inspecting, one taken out of the team, a basic user in the team and one outside it.

## Why is the unread count a UNION ALL and not one GROUP BY?
- Each discussion's count then walks `idx_channel` from the reader's own place. One `GROUP BY` over the ranges joined with `OR` left that index for the primary key when one discussion held 100,000 unread messages: 174 ms, against 115 ms for the UNION ALL and 124 ms one by one (MariaDB 10.11).

## What does it cost now?
Sandbox, an administrator, 45 channels, 45 discussions (34 listed), 40 direct messages; median of five.

| Request | Queries before → after | CPU ms | Time ms |
|---|---|---|---|
| Live look (`ws_sync`) | 305 → 63 | 13 → 8 | 38 → 20 |
| My tasks, the page | 320 → 78 | 37 → 33 | 72 → 56 |
| My notes, the page | 317 → 75 | 39 → 36 | 72 → 58 |
| Board, the page | 315 → 73 | 35 → 35 | 71 → 59 |

- With one row of each kind: look 66 → 63, pages 76-81 → 73-78.

## What is left?
- `ws_channels_for()` still counts every unread message of a channel in the live look, and opening a channel with discussions still asks each discussion on its own (`ws_thread_present()`).
