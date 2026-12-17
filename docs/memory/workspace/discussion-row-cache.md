---
name: discussion-row-cache
description: ws_thread() caches a discussion's ws_threads row per request; every write to ws_threads calls ws_thread_forget(); a purge deletes the discussion's ws_channel_agents rows (bug hunt "discussions")
---

## Why does a write to `ws_threads` call `ws_thread_forget()`?
- `ws_thread()` (`includes/workspace/frame.php`) keeps the rows it read for the rest of the request. Its key carries `$GLOBALS['ws_thread_generation']`, which `ws_thread_forget()` moves.
- Every function that inserts, updates or deletes `ws_threads` calls it after the write: `ws_thread_start()`, `ws_thread_conclude()`, `ws_thread_assistant_asked()`, `ws_thread_follow_set()`, `ws_threads_purge()`. `ws_thread_conclude_left()` writes through `ws_thread_conclude()`. A new writer does the same; `tests/workspace_thread_cache_test.php` reads these five.
- The symptom it fixed: POST `/workspace/threads/{id}/close` answered `closed: false` with no `closed_at`, POST `…/follow` answered the agent followed before, and a discussion started from an agent's answer answered `follow: ''`. Each read the row cached before its own write. The panel was not hit: it reads again in a new request.

## What does a purge delete beside the discussion's messages?
- `ws_threads_purge()` also deletes the discussion's `ws_channel_agents` rows (when `ws_agents_ready()`), the agents added in its people panel (`discussion-agents-panel.md`).
- The symptom it fixed: the rows outlived the discussion. An agent with a scheduled wake whose only channel was the discussion went on making wake requests for a channel that no longer exists, and the agent's channel lists counted it.
