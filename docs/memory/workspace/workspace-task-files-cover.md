---
name: workspace-task-files-cover
description: A task's files and cover (BD7): the drawer's "Files" from its file tags, "Use as cover", ws_tasks.cover_file_id, the Board card's cover and "Show covers", the paper clip, the API
module: ws_task_files
---

## Where do a task's files come from?
- From its `<#file:ID>` tags: the description's and the notes' tags already stand in `ws_refs` (`source_type` 'task', description first, then notes in the order tagged). No file table; `ws_task_file_refs_map()` reads them for many tasks at once (`includes/fn/ws_task_files.php`).
- A file deleted since it was tagged is left out; a file the reader may not open is listed without its link (`ws_refs_resolve()` decides, as for "Tagged records").

## What does the task drawer show?
- The fold row "Files" before "Tagged records", with the count: file cards two a row (one at 575.98 px and under): a 44 px picture or the extension tile, the name (a link), the size and "Cover" on the cover shown. A card's "⋯" holds "Use as cover" (pictures only, for who may change the task), "Open", "Download" (`filesPart()` in `workspace_task_read.js`).
- "Add a file" (dashed, as high as a card) sends the file as the channel's writing box does (`ws_attach`, words `<#task:N>`, so the channel shows it), takes the `file_id` that `ws_attach` now answers and saves the task with `<#file:N>` added at the description's end. A task whose channel the reader cannot read offers no "Add a file".

## How is the cover chosen?
- `ws_tasks.cover_file_id` INT (2026.11.0, 11.0.309; owner approved 2026-12-04): a tagged file id once chosen, 0 by itself, -1 none.
- Shown: the chosen picture while still tagged and openable, else the first such picture, else the main picture of the first tagged product, else none; -1 shows none (`ws_task_cover_choice()`, pure). A picture is jpg, jpeg, png, gif, webp, avif by name; SVG is not.
- "Use as cover" calls `ws_task_cover` (panel action): the pressed picture, or -1 when it is the cover shown already ("a second press takes it off", `ws_task_cover_pressed()`). Only a tagged picture is taken.

## Where does the cover and the paper clip show?
- Channel Board: the cover 16:9 across the card's top, its 320 px copy (`ws_file_thumb_url()`), read for all cards at once in `ws_channel_board()` (`ws_task_covers_map()`).
- "Show covers" is a switch row at the foot of the Board's "Filter", on at first, kept per browser (`localStorage` `ws-board-covers`); it puts no tag under the bar and is hidden in the List view. Off, it also hides the cover of a task's card message in the conversation (`html.ws-covers-off`).
- The cover's margins, width and top corners read the card's `--ws-cb-pad-top`, `--ws-cb-pad-x` and `--ws-cb-radius`, set beside its padding and corner in `.ws-pane-board .ws-cb-card`. Before #13401 they followed an overridden padding: the picture stuck out 3 px.
- The paper clip with the count (`files_count` of `ws_tasks_list()`, one query for the list) on Board cards (My Tasks' Board too), List view and My Tasks rows; never a picture there.
- The clip counts only tagged files that still have a row in `files`, as the drawer's list does (`ws_task_files_count_map()`, the pure `ws_task_files_count_existing()`). Before #13401 a deleted file was counted (#13207).
- A card's last line keeps its faces: it does not wrap; the due text ends in an ellipsis and under 260 px the steps' bar goes ("3/8" stays).
- On a phone a switch row of "Filter" ("Show covers", "Show cancelled") is at least 40 px high.

## What does the API give?
- `GET /workspace/tasks/{id}` and the lists: `files` (file ids in tag order) and `cover` (`file_id` or null for a product's picture, `url`, `chosen`), null when nothing shows. The cover is read only for a task that tags a file or a product. Choosing a cover has no API route yet.

Related: docs/memory/plans/workspace-board-depth-card.md, docs/memory/workspace/workspace-task-read-page.md, docs/memory/workspace/workspace-channel-board-look.md
