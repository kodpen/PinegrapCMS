---
name: direct-messages-unread-count
description: How a direct message's unread lines are counted: a group of files counts once, by its head, in the list's row, GET /workspace/directs, sync and the Workspace row's badge (#14471)
module: ws_file_groups
---

## What counts as an unread line of a direct message?
- A line the other person wrote after the person's read mark (`last_read_id`), not deleted, not a system line. A group of files sent at once (`file_group`) counts once, by its head (`ws_file_group_counted_sql('msg')`), as a channel's count does in `ws_channels_for()`.

## Which counts read it?
- `ws_directs_for()` (`includes/workspace/direct.php`): the unread subquery of each talk. It feeds the Workspace list's "Direct messages" rows and their sum (`ws_direct_side()`), `GET /workspace/directs` and the `directs` of `GET /workspace/sync` (`ws_api_directs_rows()`).
- `ws_direct_unread_count()` (`includes/workspace/access.php`): the direct messages' part of slot 23's badge (`fn/output.php`) and of `notice_places.php`.
- Both also leave out a line the person deleted for themselves (`ws_unread_hidden_sql()`), and the row's count keeps only talks the list draws (`ws_direct_listed_sql()`): `unread-counts-hunt.md`.
- A new count of direct messages' unread lines appends the same condition; `tests/workspace_direct_test.php` (`test_workspace_direct_unread_counts_a_file_group_once`) holds both.

## What was wrong before?
- Both counts left the condition out: five files sent at once in a direct message showed 5 unread on the row, in `GET /workspace/directs` and added 5 to the Workspace row, while the same group in a channel counted 1. Fixed by issue #14471.
