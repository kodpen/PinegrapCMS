---
name: clean-up-tool-folder-rows
description: Clean Up shows what a retired folder holds before deleting it (architect, 2026-12-18, hunt #16241): the row's file count, the names on opening, the list key, the fix's confirmation
---

## What does a retired folder's row show?
- Architect (2026-12-18, agent channel message 3491): the number of files in it ("layouts · folder, 14 files") and, opened, their paths: the first 50, then "and N more".
- Which file is the site's own cannot be told, so all are shown. No file is ticked by itself: the folder still goes whole.

## What else follows?
- The list's key (`pg_clean_up_list_key()`) covers the files inside: a file added after the list was shown stops the run, as any other change of the list does.
- "Fix the selected" shows no list, so its confirmation names the number of files in the retired folders.

## Why?
- A retired folder (`files`, `layouts`, the old image editor's library …) was one row: a file a site had put inside went with it unseen, and the delete cannot be undone (hunt #16241 left it as a behaviour question).
- Owner (2026-12-13, `workflow/decisions-made-product-228.md`): the list is shown in place, where the cleaning happens. What a folder holds is part of what is deleted.

Related: docs/memory/platform/clean-up-tool-hunt.md, docs/memory/ui/settings-maintenance-scan-clean-up.md, docs/memory/platform/clean-up-tool-file-list.md
