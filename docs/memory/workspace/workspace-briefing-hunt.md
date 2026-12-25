---
name: workspace-briefing-hunt
description: The bug hunt of the Workspace channel greeting (includes/workspace/briefing.php, #13639): the four faults it fixed and what read clean
---

## What did the hunt read?
- `includes/workspace/briefing.php`: the channel greeting (`ws_channel_briefing()`), the catch-up line, the recap and its e-mail part, `ws_dashboard_signals()`; tests `workspace_channel_briefing_test.php`, `workspace_recap_test.php`, `workspace_channel_catchup_test.php`.
- Only the catch-up line, the Sum up offer (`recap`) and `key` of the greeting reach a screen; its `lines` and `advice` are data no screen draws (`workspace/workspace-channel-catchup.md`).

## What did it fix (#13639)?
- A member of under a week who had not written yet was a "first visit": the catch-up line counted none of their unread and Sum up was not offered. Now every member's unread count.
- The recap counted each file of a group as a message (morning e-mail "5 new messages", Sum up offered for one): now `ws_file_group_counted_sql()`.
- "most from Ayşe" named the person with the most of the people's messages even when an agent wrote most of them or nobody had more than half: `ws_recap_most_from()` names only a writer of more than half.
- `ws_dashboard_signals()` counted handed-over tasks already finished in `new_tasks`, which kept "Your task list is clear." off the dashboard greeting and could hide an older open one: only open tasks still assigned to the reader count, as in `ws_recap_person()` (`ws_task_news_from_sql()`).

## What read clean?
- Undated tasks (#7068), the overdue/due-today split, mentions and their target, the event list, the AI recap's gates and its transcript bounds, the e-mail's escaping.

## What is left?
- The recap's decisions and finished tasks count from the time of the last message read, not of the last visit (no read time is stored), so a quiet channel's mail line can repeat a decision already seen; a fix needs a column.
