---
name: workspace-channel-sync-late-answer
description: A channel's look (ws_sync) answered after another channel was opened, or the discussion panel closed, is left unused as a whole; the symptom before it (#14430, PR #14508)
---

## What happens to a late ws_sync answer?
- `sync()` in workspace.js keeps the channel id it asked for (`syncedId`). When the answer is back and `self.channel` is gone or another channel, nothing of it is used: only `syncing = false` and `afterSync()`, which runs the look `open()` asked for meanwhile (`syncAgain`) or sets the timer.
- The discussion panel (`makeThreadView()`, made with `Object.create` from the screen) runs the same `sync()`, so a discussion switched or closed meanwhile gets the same guard.
- The application answers' own check (`workspace-app-answers.md`) is covered by this one.

## Why, and what was seen before? (#14430, PR #14508)
- `open()` calls `stop()`, which clears the timer but not a request already out. A's late answer added A's new messages to B's pane and `self.messages`, set `self.lastId` to A's last id (B's own new lines after it were skipped), and redrew counts, pin, call bar and the sidebar for A.
- The same channel opened again before the answer (A, B, A) takes it: it is about that channel, and `findMessage()` skips the lines already there.

## Tests?
- `tests/workspace_channel_sync_js_test.php` runs `sync()` in Node on a stand-in screen: another channel opened, the panel closed, the channel still open.
