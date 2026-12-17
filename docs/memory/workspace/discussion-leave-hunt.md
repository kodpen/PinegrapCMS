---
name: discussion-leave-hunt
description: Bug hunt of leaving a Workspace discussion and of channel membership: the last one out concludes a discussion by every door (ws_thread_conclude_left()), what read clean
---

## What was fixed?
- A discussion emptied through `DELETE /workspace/channels/{id}/members/{user_id}` (a discussion's id is a channel id, so the route reaches it) was only archived by `ws_channel_leave()`'s owner hand-over: `closed_at` and `purge_at` stayed 0, so `ws_threads_purge()` never deleted it and it never showed as concluded.
- Now `ws_channel_leave()` calls `ws_thread_conclude_left()` (`threads.php`) for a discussion: once nobody is left (`ws_thread_left_concludes()`, pure), it is concluded through `ws_thread_conclude()`, with the line a person's Conclude writes (`ws_thread_conclude_line()`, naming who left last and the date it is kept until), the purge after `WS_THREAD_KEEP_DAYS`, and its message's bar is touched. `ws_thread_leave()` is now only `ws_channel_leave()`.

## What read clean?
- Joining (`ws_channel_join()`, public only; the API join refuses a discussion), adding people (`ws_channel_add_members()`: guests' rooms staff only, a discussion only people who read its channel), making a channel public or private and the API forecast of who gains or loses it (`ws_api_channel_kind_forecast()`), owner hand-over on leave, `/leave` (refused in a discussion by `ws_command_runs_here()`).
- Mentions: `ws_message_mention_people()`, `ws_message_notify_mentions()`, `ws_message_everyone()`, the mention invite of people outside the channel.
- Task covers and files (`fn/ws_task_files.php`, `api_task_files.php`), the repeat rule's dates (`ws_recurrence_nth()`, `ws_recurrence_next()`: month ends, 29 February, every n-th week on chosen days, across a clock change), `ical_zone.php`.

## What was left?
- Whether an application may leave a discussion: settled since, it may by either door (`discussion-leave-by-application.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/discussion-row-cache.md
