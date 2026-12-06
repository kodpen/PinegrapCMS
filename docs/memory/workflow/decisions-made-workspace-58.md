---
name: decisions-made-workspace-58
description: Decisions made, workspace part 58 (2026-12-05): a message deleted for everyone leaves its file in the task that tags it, and the delete confirmation says so
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-57.md`.

## What does a delete for everyone do to a file a task also tags? (owner, 2026-12-05, agent channel poll 43, message 527)
- Asked for issue #13208 point 2 (PR #13431). The task drawer's "Add a file" posts a channel message. Deleting that message for everyone (`ws_message_delete()`) takes the file out of the channel's Files tab, while the task's `<#file:N>` tag and the `files` row stay: the task still lists the file and wears it as its cover.
- Owner: "Görev dosyayı korusun". Not chosen: the file leaves the task too (the delete would drop the file's tags from the channel's tasks, and the cover would fall back).
- Decided: the delete takes only the message. The task keeps the file, its tag and its cover.
- The delete confirmation of a message whose file a task tags says so and names the task ("The task G-12 keeps this file").
- A running site changes only by that line in the confirmation: a message delete rewrites no saved task text.

## What are the architect's readings, not his words?
- A task that still lists and wears the file of a message deleted for everyone is the decided behaviour: a finding that calls it a leak or a missed clean-up is answered by this entry.
- The line is shown where the confirmation is built (`ws_message_delete_check()`), for every task that tags the file, not only the one whose drawer sent it.

Related: docs/memory/workspace/workspace-task-files-cover.md
