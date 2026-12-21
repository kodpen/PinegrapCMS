---
name: workspace-voice-discussion-purge
description: What an expired discussion's purge does to the ws_voice rows of its recordings: moved to a message elsewhere that still carries the file, else deleted (ws_voice_channel_purge(), #17091)
---

## What happens to a discussion's transcripts when it is purged?
- `ws_threads_purge()` (threads.php) calls `ws_voice_channel_purge($thread_id)` before it deletes the thread's `ws_messages`; guarded by `function_exists()` and, inside, `ws_voice_schema_ready()`.
- Each `ws_voice` row with `channel_id` = the discussion: if a message outside it, not deleted, carries the same `file_id` (the channel's copy of a decision, a forward), the row moves to that message and channel, as `ws_voice_message_deleted()` does on a delete for everyone; otherwise the row is deleted.
- The files stay in the channel's folder, as the purge already decides for the discussion's other files (no `ws_upload_discard()`).

## Why? (#17091)
- The purge deleted the messages but left their `ws_voice` rows: transcripts outlived the discussion, and a recording still queued there was given up on only by the watchdog.
- Tested by wiring in `tests/workspace_voice_length_test.php` (called before the messages are deleted; the guard; move and delete).
