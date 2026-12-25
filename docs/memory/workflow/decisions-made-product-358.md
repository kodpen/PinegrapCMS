---
name: decisions-made-product-358
description: Decisions made, product part 358 (2026-12-25, architect), rules only: the Recycle Bin gives nobody a right, files of a deleted note or channel, a file on a record's message, a task for somebody away
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-357.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## Who opens a file in the Recycle Bin? (architect, 2026-12-25, #20448)
- This makes `decisions-made-product-352.md` exact. The bin is offline for visitors: a deleted file is withdrawn from the public, whatever its folder allowed.
- Deleting gives nobody a right: the one who deleted a file opens it in the bin only where the file's own rule lets them.
- Where the note or channel is gone and the place cannot be told: the deleter, by the line above, and an administrator.
- A restore shows nothing, so staff who cannot see a folder may put a direct message's file back into it, and only there.

## Who opens the files of a deleted note? (architect, 2026-12-25)
- Deleting a note never widens who can open a file. A file that was opened by the note's rule keeps to the note's author and an administrator; where the author cannot be told, an administrator alone. The people it was shared with lose it with the note.
- A file that stood in an ordinary folder before it was put into the note keeps the folder's rule.
- The same for a deleted channel, a deleted direct message and any record whose rule a file borrowed. No data step: files already left behind follow the rule from the update on.

## Who opens a file sent with a message on a record? (architect, 2026-12-25)
- Whoever the page shows the message to: the file asks the question the page asks, from one function, on every way to the content. Editors, the sender, watchers and a guest in their own session keep opening it.

## May a task be handed to somebody who is away? (architect, 2026-12-25)
- One function answers it, and saving, moving, a drag on the board, a bulk move, the API and MCP all ask it; the refusal reads the same from every door.
