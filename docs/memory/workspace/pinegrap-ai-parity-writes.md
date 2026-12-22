---
name: pinegrap-ai-parity-writes
description: The parity register's writes lists (PP5c): each write route of files, tasks, notes and plans against Pinegrap AI's tool or the step that owes it (PP5e); the test; commands as plumbing
---

## What does a family's writes list hold?
- A family may hold `writes`: each write route (every method but GET) => the tool that does it (`propose_change:<kind>` names the change kind), the step that owes it, or `left_out:<file>` with the decision that leaves it out (`ws_ai_parity_left_out()`; the test asks that the file is there). Its `step` is then read from the list (`ws_ai_parity_writes_step()`): the first write naming a step, '' when every write has its tool.
- The test holds every write route of such a family in its list, each tool among the family's tools and each kind classed by the leave card (`ws_talk_leave_kinds()`; `ws_change_types()` drops a kind whose table a test run lacks).
- Files, tasks, notes and plans list theirs (PP5c): no family names PP5. What has a tool: a task made, changed, completed or binned (`propose_change:task`), a task note made (`add_task_note`), a note made or changed (`propose_change:note`), a plan item made (`propose_change:plan_item`), a task's proposed changes (`propose_change`).
- A task's cover, column, labels, checklist item added and ticked are `propose_change:task`, a file put on a task (`workspace.tasks.files.create`) `propose_change:task_file` (PP5d, `workspace-task-parts-assistants.md`).
- Files have their tools (PP5e, `workspace-file-ai-writes.md`): a file posted, made or replaced in a channel (`propose_change:channel_file`), a message's file edited, replaced or copied (`propose_change:message_file`).
- Still owed: a task note changed or deleted, a task restored, copied, a checklist item made a task, its repeat, hand-over, time and timer, a board's columns, task fields and imports (still written PP5e in the register; PP5f takes them).
- Notes and note groups have their kinds (PP5g, `assistant-note-writes.md`). So have plan items, the asker's status and quiet hours (`assistant-plan-writes.md`); personal plans and the meeting link are named left out (`workflow/decisions-made-product-276.md`).
- Campaigns and translations list theirs (PP4f, `pinegrap-ai-translation-writes.md`); Claude's translation queue (`translations.jobs.*`) sits in the agents family.
- `workspace.commands.*` (an application's / commands, registered, answered and run by a chat client) sits in the agents family: plumbing, not given.

## What does a later step change?
- A step that gives a write replaces the step named on it with the tool (`propose_change:<kind>` for a kind of the leave card); when no write names a step, the family's line is cleared.
- A new write route of such a family fails the test until listed.
- PR #17348 (PP5c).

Related: pinegrap-ai-parity-register.md, pinegrap-ai-workspace-writes.md, pinegrap-ai-workspace-writes-more.md, docs/memory/plans/pinegrap-ai-claude-parity.md
