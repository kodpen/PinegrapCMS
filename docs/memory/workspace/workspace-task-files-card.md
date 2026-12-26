---
name: workspace-task-files-card
description: The task page's "Files" tiles (BD7, TL2): the binned file left out, the name as sent, "Cover" on the cover's tile, the "⋯" menu with its tick at the right, "Add", a message deleted for everyone
module: ws_task_files
---

## What does "Files" show?
- A part of the task page, drawn only when the task holds a file (`workspace-task-page-under-chips.md`): a line of tiles 104 by 78 px that scrolls sideways (`fileTiles()`, `fileCard()` in `workspace_task_read.js`). A picture fills its tile; another file shows its icon and its name with an ellipsis and `title`. The cover's tile comes first and carries a dark "Cover" pill.
- Before TL2 (#15195) the files were cards two a row in a fold row, the cover named in a size line; the tiles carry no size.

## Which files are listed, and by what name?
- A file in the Recycle Bin (its folder is the bin or inside it, `pg_recycle_bin_folder_ids()`) is left out of "Files", the paper clip and the cover choice, and is back on restore (`ws_task_files_alive()`, pure). Before #13208 a binned file stayed listed under its "pgbin_" name and stayed the cover.
- A card names a file as it was first sent into a channel (`ws_messages.file_name`, `ws_task_file_sent_names()`), as the channel's message and Files tab do; never sent: its stored label; one the reader may not open: "File" (`ws_task_files_resolve()`: the tag's rule, else the file's own gate). Before #13208 the card showed the stored name with its "[1]" suffix.

## What does a card's "⋯" hold?
- "Use as cover" (pictures only, for who may change the task; a second press takes it off), "Open", "Download"; no separator.
- "Use as cover" keeps its image icon at the left and wears the tick at the right when chosen (`tickEnd` of `ctxMenu()` in `workspace.js`, role `menuitemcheckbox`); without `tickEnd` the tick takes the icon's place, as in a set of choices.
- "Open" reads "Open it" in English, `lang('Open it')` (Turkish "Aç"): the shared `lang('Open')` is the state word ("Açık"). Before #13208 it read "Dosyayı aç".
- The "⋯" stands in the tile's top right corner, shown on hover and focus (always where nothing hovers), 36 by 36 px at 575.98 px and under.

## How is a file added?
- "Add" at the heading's right (and the File tile of "Add to the task") sends the file as the channel's writing box does (`ws_attach`, words `<#task:N>`, so the channel shows it), takes the `file_id` that `ws_attach` now answers and tags it with `add_files` (`workspace-task-files-adding.md`). A task whose channel the reader cannot read offers no "Add".

## What does deleting the file's message for everyone do to the task?
- It takes only the message (`ws_message_delete()`): the task keeps the file, its `<#file:N>` tag and its cover; no task text is rewritten. Owner (2026-12-05): the task keeps the file (decisions part 58, PR 13459).
- The delete confirmation says so under its question: "The task T-12 keeps this file." (Turkish "G-12 görevi bu dosyayı korur."), several tasks listed, a task the deleter may not see counted as "A task keeps this file." (`ws_task_files_kept_line()`, pure). `ws_message_delete_check()` answers it as `kept` (`ws_task_files_kept_by()`, a group's head with its files); the panel asks `ws_delete_check` before the dialog for a message with a file. Since #13431.

Related: docs/memory/workspace/workspace-task-files-cover.md
