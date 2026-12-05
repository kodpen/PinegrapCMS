---
name: workspace-board-depth-import
description: Plan workspace-board-depth: BD6, a Trello board's JSON export brought in when a channel is made: upload, preview, what maps to what, people matched by hand, batches, limits
---

## Where does it start?
- Where a channel is made: beside the channel templates a row "From a Trello board". It makes a new channel only; an open channel takes none.
- The pattern is the notes' import (`workspace/workspace-notes-import.md`): `upload` stages the file bound to session and user, a preview answers what would be written, `import` writes batches of a few seconds, `finish` removes the stage, `discard` drops it. Nothing is written before the person's yes.

## What is read?
- The JSON file Trello's board menu exports. Its format is checked first against a real export of today: Trello's own pages could not be opened when the plan was written, so the field names below are the reader's first task, not a promise.
- No call to Trello: no key, no account, no download of its attachments.

## What maps to what?
- The board: the channel's name and topic.
- A list: a column, in its order. The preview offers a status for each (first lists "To do", a list named like done "Done", the rest "In progress") and the person corrects it. Archived lists are left out.
- A label with a name: a channel label, its colour to the nearest of the eight tones. A label without a name gets its colour's name.
- A card: a task. Title, description (Markdown through `ws_note_import_convert()`'s rules), due date, start date, its list's column, its labels. An archived card: left out, or made "Cancelled" by a switch of the preview that starts off (owner, 2026-12-04).
- A checklist: the description's checklist, one after another under its name, ticks kept.
- A comment: a task note, starting with its writer's name and date, in the importer's name.
- A member: the preview lists the board's members and offers a team member for each by name; unmatched ones give the task to nobody. Assignments keep `ws_can_assign_to()`.
- An attachment: a line "File: name" with its address in the description. A cover, a custom field, a sticker, a vote: left out, said in the preview's warnings.

## Which limits?
- One board a file, 20 MB, 2000 cards, 12 lists (the column limit; more are refused with the count). Tasks are made by `ws_task_create()` as the importer, so rights and the channel's rules hold; bell lines and flow starts follow what `ws_template_apply()` does for a template's tasks.

## How is it cut?
- First PR: the reader (pure, `includes/workspace/board_import_trello.php`), its tests with a fixture file, the stage and the preview's answer. Second PR: the window, the mapping rows, the batches, the summary line in the new channel.
- A second source (a CSV, another tool) is a reader beside this one, on the same stage and preview.
