---
name: workspace-task-files-card
description: The task drawer's "Files" cards (BD7): the binned file left out, the name as sent, the size line with "Cover", the "⋯" menu with its tick at the right, "Add a file", a message deleted for everyone
module: ws_task_files
---

## What does the fold row "Files" show?
- Before "Tagged records", with the count: file cards two a row (one at 575.98 px and under), a 44 px picture or the extension tile with a 10 px corner, the name (a link, ellipsis and `title`), the size line (`filesPart()` in `workspace_task_read.js`).
- The cover shown is named quietly in the size line: an image icon and "Cover · 1.2 MB"; no pill, no coloured border. Before #13208 a blue pill beside the name and a blue card border took the name's room at 1440 px.

## Which files are listed, and by what name?
- A file in the Recycle Bin (its folder is the bin or inside it, `pg_recycle_bin_folder_ids()`) is left out of "Files", the paper clip and the cover choice, and is back on restore (`ws_task_files_alive()`, pure). Before #13208 a binned file stayed listed under its "pgbin_" name and stayed the cover.
- A card names a file as it was first sent into a channel (`ws_messages.file_name`, `ws_task_file_sent_names()`), as the channel's message and Files tab do; never sent, or one the reader may not open: its stored label. Before #13208 the card showed the stored name with its "[1]" suffix.

## What does a card's "⋯" hold?
- "Use as cover" (pictures only, for who may change the task; a second press takes it off), "Open", "Download"; no separator.
- "Use as cover" keeps its image icon at the left and wears the tick at the right when chosen (`tickEnd` of `ctxMenu()` in `workspace.js`, role `menuitemcheckbox`); without `tickEnd` the tick takes the icon's place, as in a set of choices.
- "Open" reads "Open it" in English, `lang('Open it')` (Turkish "Aç"): the shared `lang('Open')` is the state word ("Açık"). Before #13208 it read "Dosyayı aç".
- The "⋯" is 40 by 40 px at 575.98 px and under, a finger's target (28 px before #13208).

## How is a file added?
- "Add a file" (dashed, as high as a card) sends the file as the channel's writing box does (`ws_attach`, words `<#task:N>`, so the channel shows it), takes the `file_id` that `ws_attach` now answers and saves the task with `<#file:N>` added at the description's end. A task whose channel the reader cannot read offers no "Add a file".

## What does deleting the file's message for everyone do to the task?
- It takes only the message (`ws_message_delete()`): the task keeps the file, its `<#file:N>` tag and its cover; no task text is rewritten. Owner (2026-12-05): the task keeps the file (decisions part 58, PR 13459).
- The delete confirmation says so under its question: "The task T-12 keeps this file." (Turkish "G-12 görevi bu dosyayı korur."), several tasks listed, a task the deleter may not see counted as "A task keeps this file." (`ws_task_files_kept_line()`, pure). `ws_message_delete_check()` answers it as `kept` (`ws_task_files_kept_by()`, a group's head with its files); the panel asks `ws_delete_check` before the dialog for a message with a file. Since #13431.

Related: docs/memory/workspace/workspace-task-files-cover.md
