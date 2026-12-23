---
name: panel-slow-connection-hunt
description: Bug hunt of the panel and the Workspace on a slow or broken line (2026-12-22): answers held back, requests dropped, answers lost after the work was done; what was fixed, what read clean, what is left
---

## How was it driven?
- A browser on the sandbox with a request held back, dropped before the server, or dropped after it (Playwright's `route()`: `route.fetch()` runs the server, `route.abort()` loses the answer). Start the sandbox's server with `PHP_CLI_SERVER_WORKERS=4`, or one held request stops the others.

## What was fixed?
- Page Design Studio: what was changed while a slow save ran counted as saved: no unsaved mark, no question on leaving. `_pgSentMark()` / `_pgChangedSince()` / `_pgKeepUnsaved()` around the reply keep it unsaved.
- A Workspace write whose answer was lost made a second message, task, note or file: `workspace/panel-write-sent-again.md`.
- Channel box: the answer of a slow send wiped the words typed since, or the text typed in another channel opened meanwhile, with its draft; Send there did nothing until then. `sending()` and `clearSent()` keep a send to its own channel and its own words.
- Channels: of two pressed one after the other the first could open last; "Load older" put one channel's lines into another and stayed locked after a failure; an opening without an answer emptied the screen.
- My Notes: the same with two notes, or a note and New note (the words then went into the other note); a file still uploading was linked in the note opened meanwhile.
- "Failed to fetch" stood in the Workspace's and the Studio's notices.
- Data table cell: a lost answer, sent again, said "Somebody changed this row meanwhile" about the person's own change (`ownChange()`).
- Quick note in the header: words typed while it was being saved were wiped.

## What read clean?
- The list table driver (search, sort, endless scroll): older answers are dropped, a failure offers a retry. My Tasks, Planning Board, Work Calendar, My calendar and Timeline count their requests. Contacts' quick edit sent again. The Translations screen.
- A record's edit form asks the server first and is sent once (`form-keeper.md`). The canvas's upload in parts takes up where it stopped.

## What is left, as issues?
- File Manager: a file whose answer was lost is said to have failed, is not listed, and a second upload makes a copy (`view_folders.php`).
- Page Design Studio: a new design whose first save lost its answer cannot be saved under its name any more.

## What was not tried?
- A call, the flow canvas, the conversation screens, Artifact Canvas, an import file of a list screen, Safari and Firefox.

Tests: `workspace_slow_line_test.php`, `panel_sent_once_test.php`, `designer_save_slow_line_test.php`.

Related: docs/memory/ui/panel-unsaved-work-hunt.md, docs/memory/platform/visitor-slow-connection-hunt.md
