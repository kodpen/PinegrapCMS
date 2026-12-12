---
name: decisions-made-workspace-70
description: Decisions made, workspace part 70 (2026-12-12): a task's cover row offers Add (this device) and Select (the task's pictures or the file manager)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-69.md`.

## Can a task's cover be chosen from an existing file? (owner, 2026-12-12, agent channel message 1943)
- What he met: a Board card's "⋯" menu showed "Add a cover…", which only uploaded from the device (a task with pictures showed its own pictures and "Upload a picture"). His words: "add a cover alanında dosya seçmede olsa iyi olurdu … Select A Cover diyip açılır menüden add - Select diyemez miyiz".
- Why it was missing: part 68 said "a file is added as the drawer's Add a file", which covers uploads only; the file manager was never offered there.
- Owner (2026-12-12, agent channel message 1943): the cover row reads "Select a cover…" ("Change the cover…" while one shows) and opens "Add" and "Select"; Select includes the file manager, beside the task's own pictures.
- How: a file manager pick goes as the paperclip's "From the file manager" (the one picker, kind `channel_file`; `ws_library_attach` posts a copy into the task's channel), is tagged on the task as "Add a file" tags it and becomes the cover with `ws_task_cover`. Same refusals: not a picture, refused kinds, closed folders.
- No new data: no table, column or API route; `ws_library_attach` also answers with the copy's `file_id`.
- For running sites: nothing a site holds changes; the menu row gets a second step.

Related: docs/memory/workspace/workspace-task-cover-select.md, docs/memory/workspace/workspace-board-card-menu.md, docs/memory/workspace/workspace-file-manager-files.md
