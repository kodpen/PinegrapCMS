---
name: channel-year-old-hunt
description: Bug hunt of a Workspace channel with twenty thousand messages (PR #18821): coming back after weeks, jumping to an old message, other tabs, search, Decisions, discussions; fixed, read clean, left
---

## Which situation was played?
- On a sandbox: 20,000 messages in a year, 400 files, 360 decisions, polls, 30 discussions, 220 tasks, a writer whose account is gone; a member back after three weeks with 1,135 unread, and somebody who is not in a private channel.

## What was fixed?
- A jump to an old message joined 200 later lines to it at every look, called them new, and the arrow stopped at the last one loaded. The screen now holds a window and reads on: `workspace-channel-window.md`.
- A message sent from there did not appear; an earlier version could not be read on past 30 lines after the message.
- A message that came while Files, Decisions or the board was open was marked read and never drawn in the conversation: `sync()` (workspace.js) now keeps it in `messages` on every tab.
- The search found nothing when the newest 200 hits were in channels the person cannot read: `workspace-channel-search-scope.md`.
- Decisions past the 300th could not be reached, and the export left them out: `workspace-channel-decisions-tab.md`.
- The catch-up line said "500 new messages" for any number above it (`ws_channel_new_since()`), and the "New" line counted only the loaded part: `workspace-channel-new-line.md`.
- A discussion opened from the bell or a link did not show the message it is about unless the channel had it loaded, nor that it was deleted: `workspace-thread-source-fold.md`.
- Tests: `tests/workspace_channel_long_test.php`, `tests/workspace_new_line_test.php`.

## What read clean?
- Time at 20,000 messages: opening, a look, the page before, the timeline, Files, Decisions, search, the board and Today take 8 to 63 ms in the database each, 40 to 520 queries; no wait of seconds. MariaDB was measured, not MySQL 8.
- Files: 200 at a time, Show older files reaches the first one. A deleted discussion starter keeps its line and its discussion. A gone writer reads "Former member". A new member's read mark starts at the newest message; everything before it can be read.

## What was left?
- `ws_channel_files` asks a file's name and canvas parts row by row (some 520 queries a page of 200), the board each task's channel (some 300): 20 to 30 ms, no fault met.
- A poll option's picture is picked among the newest 200 files of the channel only.
- The search box shows eight hits a group and says nothing of more.

Related: docs/memory/workspace/unread-counts-hunt.md, docs/memory/workspace/workspace-screen-load-cost.md
