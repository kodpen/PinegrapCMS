---
name: discussion-panel-tab-return
description: A discussion open beside a channel keeps looking for new messages after the browser tab was hidden: panelLooks() wakes the panel with the channel on visibilitychange and focus (#15521)
---

## Why did an agent question in an open discussion show only after a reload?
- The discussion panel (`makeThreadView()` in workspace.js) is its own view with its own `sync()` timer. `schedule()` sets no timer while `document.hidden`, so a hidden tab stops every view's looks.
- Coming back (`visibilitychange`) and the window's `focus` restarted only the channel screen's looks. The panel stayed silent: anything posted into the open discussion afterwards (seen with three agent questions, `POST /workspace/channels/{id}/polls`) appeared only after a reload or once the person wrote there themselves.

## What happens now?
- `panelLooks(main)` (pure) answers the discussion panel while a discussion is open in it, else nothing. After the channel screen, the `visibilitychange` handler syncs and reschedules it, and `focus` syncs it (PR for #15521).
- Tests: `tests/workspace_thread_wake_test.php`.

## Is a poll's message drawn differently in a discussion?
- No. The panel reads `ws_sync` with the discussion's channel id and draws a poll as the channel does; the late poll rows are covered by `poll-message-arrival.md`.
