---
name: ai-search-runs-hunt
description: Bug hunt of Pinegrap AI's search_messages, filtered search_records, read_flow_runs and list_waiting (search_ai.php, runs_ai.php): what was fixed, what read clean
---

## What did the hunt fix? (2026-12)
- `search_messages` with a channel by name always answered "no such channel": the found label `#name` was compared with the name stripped of its `#`.
- `search_messages` read twice the page before the AI channel gate: hits in the asker's private channels (closed to Pinegrap AI by default) left open channels' hits out.
- Filtered `search_records`: skipped holidays came back as plan items; yearly plan items were found in their first year only; only the site's first 60 rows were read before dropping what the asker may not see.
- `list_waiting` read 20 agent questions while it offers 30.
- Filtered `search_records` of tasks by `assignee` missed a person named in Turkish capitals when the model wrote the name in another case ("ilker" for İlker, "Işıl" for IŞIL): `ws_search_ai_assignee_id()` compared with `mb_strtolower()` alone, which turns İ into i and a combining dot. It now folds both sides with `ws_fold()`, as the Workspace's searches do.

## What read clean?
- Reach: every message hit passes `ws_can_read_channel()`, `ws_ai_channel_allowed()`, `ws_ai_loop_channel_allowed()`, not a box's room; hidden messages left out. A direct message is never reached: nobody manages a DM (`ws_can_manage_channel()`), so its `ai_access` stays 0 and `ws_ai_channel_allowed()` refuses it; a guest's room and its discussions too.
- Records: `ws_refs_resolve()` hides calendar events (calendars of role 3) and plan items (board scope); tasks also `ws_can_see_task()` and the task channel's AI gate. The kind must be readable before the filters run.
- SQL: words through `escape_like()` and `e()`, days validated by `checkdate()`, statuses from a fixed list, ids cast.
- Flow runs: view access by `ws_flow_for()`, each run's own access in `ws_flow_runs_list()`, a run of a closed channel passed over; the failed box's sentence as the run screen shows it to that person.
- Waiting: DM inbox lines left out in SQL; each line's channel and its task's channel gated; note lines give only the note's lock name; a plan reminder says only that one came.

## What was left?
- Nothing open: a repeating calendar event, then matched by its first date only, is found by any of its dates since PR #22420 (`workspace-event-search-any-date.md`).

Related: workspace-ai-search-messages.md, workspace-ai-flow-runs-waiting.md
