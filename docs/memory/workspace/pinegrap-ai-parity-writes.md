---
name: pinegrap-ai-parity-writes
description: The parity register's writes lists: each write route of every given family against Pinegrap AI's tool, what is owed, or the reason it is left out; the test; commands as plumbing
---

## What does a family's writes list hold?
- `ws_ai_parity_writes()` (`includes/workspace/ai_parity_writes.php`): each write route (every method but GET) of a family that is given => the tool that does it (`propose_change:<kind>` names the change kind), `owed:<what a person would miss>`, or `left_out:<file under docs/memory>` (`ws_ai_parity_left_out()`; the test asks that the file is there). `step` is 'owed' while a row is (`ws_ai_parity_writes_step()`). A `_post` twin has no row.
- The test holds every write route of a given family in its list, each tool among the family's tools and each kind among the kinds the code has.
- What has a tool in files, tasks, notes and plans: a task made, changed, completed or binned (`propose_change:task`), a task note made (`add_task_note`), a note made or changed (`propose_change:note`), a plan item made (`propose_change:plan_item`), a task's proposed changes (`propose_change`).
- A task's cover, column, labels, checklist item added and ticked are `propose_change:task`, a file put on a task (`workspace.tasks.files.create`) `propose_change:task_file` (PP5d, `workspace-task-parts-assistants.md`).
- Files have their tools (PP5e, `workspace-file-ai-writes.md`): a file posted, made or replaced in a channel (`propose_change:channel_file`), a message's file edited, replaced or copied (`propose_change:message_file`).
- The rest of a task has its kinds (PP5f, `assistant-task-rest-writes.md`). So have a board's columns, task fields and imports (`assistant-board-writes.md`).
- Notes and note groups have their kinds (PP5g, `assistant-note-writes.md`). So have plan items, the asker's status and quiet hours (`assistant-plan-writes.md`); personal plans and the meeting link are named left out (`workflow/decisions-made-product-276.md`).
- A message's mark, its checklist item made a task and an approval about a task have their kinds (AA6, `assistant-talk-to-work.md`).
- Campaigns and translations: `pinegrap-ai-translation-writes.md`; Claude's translation queue (`translations.jobs.*`) sits in the agents family.
- `workspace.commands.*` (an application's / commands, registered, answered and run by a chat client) sits in the agents family: plumbing, not given.

## Several new records in one answer?
- Each has a name, one engine for Pinegrap AI, Claude and `workspace.changes.propose` (`assistant-new-records.md`).

## What does a later step change?
- A step that gives a write replaces the owed row with the tool (`propose_change:<kind>`); when no row is owed, the family's line on the card reads as had.
- A new write route fails the test until it has its row; the test prints the line.

Related: pinegrap-ai-parity-register.md, pinegrap-ai-parity-two-way.md, pinegrap-ai-workspace-writes.md, pinegrap-ai-workspace-writes-more.md, docs/memory/plans/pinegrap-ai-claude-parity.md
