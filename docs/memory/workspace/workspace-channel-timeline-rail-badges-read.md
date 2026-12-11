---
name: workspace-channel-timeline-rail-badges-read
description: The timeline rail's accent "New" badge goes once its messages were read in the visit (newLineRead()); the amber replies badge and the discussion bar's count go once the discussion is opened
---

## When does the rail's accent "New" badge go?
- Once the messages the "New" line counts were read in this visit: the first and the last of them have each come on the screen (`visibleMessages()`), or Go to new messages / Go to where you were mentioned was used. Then it stays gone for the visit.
- `newLineRead(seen, messages, mark, upto, range, went)` (pure, workspace.js) decides it with the same mark, upto and passing-over rules as `newLineAt()`; `test_workspace_new_line_read_once_its_messages_came_on_the_screen` in `tests/workspace_new_line_test.php` runs it under node.
- The state is `app.newRead` (`{top, end, read}`), reset where `readMark` / `readMarkUpto` are taken (`ws_channel_open`), so a jump inside the same channel keeps it. `timelineMarks()` takes in the screen's range on every frame of the timeline (scroll, sync, draw); the catch-up Go calls `scrolled()` so the badge goes at once.
- The rose "New" line in the conversation stays for the visit (`workspace-channel-new-line.md`); the catch-up line keeps its own rules (`workspace-channel-catchup-dismiss.md`).

## When does the amber replies badge go?
- When the discussion is opened (`makeThreadView()`'s load): its root message's `thread.unread` in the open channel goes to 0, its bar under the message is drawn again without the count, and the rail redraws without the amber badge.

## What was the fault?
- Owner (2026-12-11, agent channel message 1535, with a screenshot): after reading the new messages and the mentions in the open channel, the accent badge and its count stood on the rail until the page was reloaded. `timelineMarks()` drew it from `newLineAt()` alone, which stands for the whole visit. The amber badge had the same fault: opening a discussion read it on the server, but the channel's copy of `thread.unread` was never cleared.

Related: docs/memory/workspace/workspace-channel-timeline-rail.md, docs/memory/workspace/workspace-channel-new-line.md
