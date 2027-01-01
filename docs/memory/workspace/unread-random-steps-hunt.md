---
name: unread-random-steps-hunt
description: Bug hunt of the Workspace's unread numbers under random steps with a count of its own after every step (2027-01-01, #24276): seven faults fixed, what held and what was left
---

## What was fixed? (all tried on a sandbox, #24276)
- Taken off a task, or its channel or department changed, before "gave you a task" was read: My Tasks and the menu kept a number nothing could clear, as no list shows the task (`ws_inbox_task_reach_lost()`).
- "Mark as unread" on a bell row of the Workspace: only the bell knew it, and the next line read anywhere took it back (`ui/bell-read-rule.md`).
- "Mark all as read" in the bell left lines out of reach counted, and its answer named no Workspace count: the menu kept its number until a reload.
- Joining a discussion started at message 0: somebody who left and came back met every old line as unread. It starts at the newest, as a channel does.
- A line about a channel its reader had left ("approval decided", a guest's answer, a canvas edited, an agent's answer, a mail not sent): shown nowhere, counted by the inbox. `ws_notify_reader()` writes none. A scheduled message not posted for that reason names no channel, so its writer hears of it.
- An edit that adds @everyone or a department rang again somebody the message had told already.
- A mail conversation given on or closed: `mail-notices-and-event.md`.
- Lines left standing before stay until the bell's Mark all as read.

## What must new code do?
- Tell somebody who may have left the channel since through `ws_notify_reader()`, not `ws_notify()`; not somebody being added in the same request, whose membership may not be read again yet.
- A new way a person loses sight of a task calls `ws_inbox_task_reach_lost()`.

## What held?
- About 2,800 steps in ten walks with the fixes in (the longest 1,100), some 70 kinds: messages, files, discussions, polls, approvals, receipts, tasks and their bin, notes, channels, groups, departments, a guest, an application, accounts switched off and deleted, the bell; 165 more on Incoming e-mail alone, its number against the list's rows.
- After every step, for six people: each channel, discussion and direct message against the walk's own set of unseen messages; the list's sum against its parts; the bell against the unread lines; on each fifth step the menu row and `GET /workspace/sync`; tasks due against the tasks.
- Opening everything left nothing; nobody got a line for their own doing; leaving, archiving, making private, clearing, binning and bringing back left and rang nothing.
- One `ws_sync` with 3 unread messages and a mention in each channel: 47 queries for 30 channels, 53 for 300 (46 and 84 ms); the bell 29 and 29; the API's sync 58 and 58.

## What was left?
- A line about an older message that comes while its channel is open on the screen (a read receipt asked again) keeps its number there until the channel is opened again: `ws_sync` reads lines only with new messages. Reading it unseen may hide it, so it is a product question.
- "Mark as unread" in the bell moves no stamp an app's `changed_since` reads: the phone's count rises at once, its list shows the line unread at the next whole read.
- Not tried: live pages and canvases commented, assistants' own answers (no model), SMS and WhatsApp, calls, MySQL 8, a browser.

Tests: `tests/workspace_unread_random_steps_test.php`.

Related: docs/memory/workspace/unread-random-steps-script.md, docs/memory/workspace/unread-counts-hunt.md, docs/memory/workspace/notice-places-hunt.md, docs/memory/workspace/workspace-notice-places-reads.md
