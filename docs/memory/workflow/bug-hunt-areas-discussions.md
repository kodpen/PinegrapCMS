---
name: bug-hunt-areas-discussions
description: The bug hunt in Workspace discussions after PL2b (2026-12-08): threads.php and its tests; the one fault fixed (a scheduled wake in the followed ask), what read clean
---

## Which area was it?
- `discussions` (`bug-hunt-areas-13.md`): `includes/workspace/threads.php`, what PL2b (#12433) left in it once `ws_threads_ready()`, `ws_channel_is_thread()`, `ws_thread()` and `ws_thread_parent_channel()` moved to `frame.php`. An earlier hunt read the file before PL2b (`bug-hunt-areas-threads.md`, PR #13611).

## What was fixed?
- A registry agent whose only channel is a discussion has its scheduled wakes made there (`ws_agent_wake_channel()`, a `ws_ai_requests` row with `message_id` 0). `ws_thread_follow_ask()` read it as an open request of the followed agent.
- Its symptom: a sent wake kept a person's message from being asked (no answer came), a queued one was deleted as a follow request in favour of the new message (the scheduled run was lost). The query reads only requests a message asked (`message_id > 0`); `tests/workspace_thread_follow_test.php`.

## What was read and found clean?
- The moved functions and their callers: every write to `ws_threads` still calls `ws_thread_forget()`; `ws_thread_parent_channel()` reads `ws_channel()`, which keeps no cache, so a conclude is seen at once.
- Start (refusals, title fallbacks, author taken in, the opening line and the author's notice), join, leave (the last one out concludes), conclude and its one line for two at once, rename and the copies' title, the agent's conclude and its offer, the sidebar list, the copies, the purge's tables against the access rules.
- The panel offers Rename only while one may write, Conclude and Leave to the people in it; the API's close, rename, join and leave say the same refusals.

## What was left as it is?
- Conclude is offered, and writes its line, in a discussion of an archived channel: without it such a discussion would never be purged. Not changed.
- The followed Pinegrap AI's or registry agent's request that a run has claimed (`running`) does not hold back a new message: it gets its own request. Whether it should is a behaviour, not changed.
- Follow again (`ws_thread_follow_last()`) takes the newest request in the discussion, a scheduled wake included. Low harm, not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-threads.md, docs/memory/workspace/workspace-discussion-follow.md, docs/memory/workspace/discussion-row-cache.md
