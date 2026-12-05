---
name: bug-hunt-areas-threads
description: Bug hunt of Workspace message discussions (includes/workspace/threads.php, PR #13611): four faults fixed, what read clean
---

## What did the hunt read?
- `includes/workspace/threads.php` and its tests: who may start, join and read a discussion, conclude, rename, leave, the followed agent, the copies into the channel (`ws_thread_copy_sync()`, `ws_thread_copies_map()`), the bar under the message (`ws_thread_present()`), the purge. Tests: `tests/workspace_threads_test.php`.

## What did it fix?
- The bar's reply count ("4 replies") counted each file of a group sent together; it now counts a group once, by its head (`ws_file_group_counted_sql()`), as the unread count beside it does.
- An administrator who opened a private channel for inspection saw Join under its discussions and could join, read and write in them. `ws_thread_can_join()` now asks `ws_can_post_channel()` of the channel: inspection reads a channel, it never makes the reader take part.
- Stop and Follow again worked, and wrote a line, in a discussion of an archived channel, where nothing is written. `ws_thread_follow_refusal()` refuses with "This channel is archived…", and the header offers neither.
- Leaving a discussion wrote "X left the channel" in it, also in a concluded one kept as it was. `ws_channel_leave()` now writes "X left the discussion", and no line in a concluded discussion.

## What read clean?
- Starting (refusals, the author taken in only while they read the channel, one discussion per message), concluding (one line for two at once), an agent's conclude and its offer, rename, the followed agent's choice and ask, the copies (made, kept in step, a deleted copy staying deleted, the task's own message moved to the copy), the sidebar list, the purge's tables.

## What was left as it is?
- Join marks every earlier reply unread (`last_read_id` 0), while Bring people in starts at the last message: a behaviour, not changed.
- A member of a discussion who lost the private channel but opens it for inspection reads the discussion again (`ws_can_read_channel()` in `access.php`); not changed here.
