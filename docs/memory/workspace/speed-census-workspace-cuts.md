---
name: speed-census-workspace-cuts
description: Causes A-I of the Workspace speed census: the query that grows and its function, the cut and its expected size, the open PR on the file, index questions with EXPLAIN, what was not measured
---

Figures: [[speed-census-workspace]]. Sizes after a cut are estimates; PRs as on 2026-12-25.

## Which query grows, and what is the cut?
- **A. Bell.** `pg_notification_ws_line_open()` (`includes/notifications.php`) reads each line's `ws_inbox` row, the reader's own `user` row again, then its channel, message, note or task (`ws_inbox_row_visible()`, `notify.php`, #20853). The list does it for every row kept, no page, and again in `ws_bell_describe()`. Cut: user row once, records by id list, a page of rows: count 731 → ~40, list → ~130, `ws_inbox` → ~60.
- **B. Workspace list.** `ws_threads_for()` (`threads.php`, #20839): parent channel and unread count a discussion (90). `ws_directs_for()` (`direct.php`): `ws_rights_for_id()` a person (120). Cut: `ws_channels_by_ids()`, one grouped count, rights by list: look 270 → ~65, pages 305 → ~100. First to do: every page and look gains.
- **C. Discussions.** `ws_thread_present()` asks about 20 a discussion, most in `ws_thread_follow_last()` and `ws_agent_reach_rows()` (`agent_queue.php`); the API builds `ws_threads_map()` twice. Cut: by list, map once: 1,082 → ~170, 1,894 → ~130, 982 → ~60. One discussion opened: `ws_thread_about()` draws the parent message whole, 51.
- **D. Tasks.** Cut: figures and what is left in [[tasks-read-together]].
- **E. Files, mails.** Cut (#21053, `channel-messages-read-together.md`): files 262 → 162, mails 261 → 131. Left: the versions and tables of a live page card.
- **F. One read a row.** Cut in the panel (#21053): polls, approvals, receipts, agent requests, questions 653 → 375. Left: the API's agent requests (`ws_api_claude_request_present()`, `api_claude.php`, #20866 beside it), 174 → ~35; the quiet hours of each person an agent question asks (`ws_quiet_hours_delay()`).
- **G. Whole counts.** `ws_channels_for()` counts every unread message: with 100,000 unread a look takes 192 ms, not 65; cap it as `WS_SIDE_UNREAD_CAP` does. `ws_flow_task_field_lists()` (#20584) runs it for ids alone, half of the Flows page's time. "Has more" in `ws_channel_open` and `ws_messages_before` (`actions.php`, #20843, #20864) counts all older messages, 22 ms: `LIMIT 1`. Search is a `LIKE` over all messages, 86 ms or more.
- **H. One a person or channel.** `ws_capacity()`, `ws_user_department_ids()` in `ws_board()`: 126 → ~45. `ws_settings_candidates()`. `ws_library_postable()` on a Data table: 115 → ~70.
- **I. Fixed cost of opening.** `ws_channel_detail()` 42, `ws_message_payloads()` 39, `ws_channel_briefing()` 19.

## Where would `pg_db_keeping()` (#20835) help?
- Identical repeats in one request: notification list 2,510 of 3,617, API messages with discussions 1,262 of 1,894, a channel with discussions 411 of 1,082, bell count 165 of 731, `ws_inbox` 100 of 260. The growth itself stops only with the cuts. `ws_channel_open` also writes: round its drawing alone.

## Which indexes are asked of the architect?
- `ws_messages (created_at)` for `ws_calendar()`: `WHERE created_at BETWEEN … GROUP BY channel_id, quarter`. EXPLAIN: type ALL, 100,642 rows, 29 ms; with it range, 3,490 rows, 6.5 ms.
- `ws_messages (channel_id, sender_kind, sender_id)` for the count in `ws_channel_briefing()`: ALL, 24.7 ms → 0.3 ms; only a member's first seven days, weak.
- Decisions needs none: `ws_timeline_left_people()` scans twice, 34 ms each; `FORCE INDEX (idx_kind)` 0.6 ms.
- `ws_ai_requests (channel_id, id)`: not asked. The newest request of 50 discussions (`threads.php`) over 100,000 rows: 23 ms, 0.5 ms with it (2026-12-26).
- With 1 KB of `ai_state` in each row 294 ms: measure again if finished requests ever keep it.

## What was not measured?
- Calls, voice, canvases, assistant talks, Claude's request list, the API's direct messages, a user-role reader, MySQL; the state after #20813.
