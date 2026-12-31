---
name: workspace-task-files-cover
description: A task's files and cover (BD7): the drawer's "Files" from its file tags, "Use as cover", ws_tasks.cover_file_id, the Board card's cover and "Show covers", from the card, the clip, the API
module: ws_task_files
---

## Where do a task's files come from?
- From its `<#file:ID>` tags: the description's and the notes' tags already stand in `ws_refs` (`source_type` 'task', description first, then notes in the order tagged). No file table; `ws_task_file_refs_map()` reads them for many tasks at once (`includes/fn/ws_task_files.php`).
- A file deleted since it was tagged is left out; a file the reader may not open is listed without its link (`ws_refs_resolve()` decides, as for "Tagged records").

## What does the task drawer show?
- The part "Files" before "Tagged records": `workspace-task-files-card.md`.

## How is the cover chosen?
- `ws_tasks.cover_file_id` INT (2026.11.0, 11.0.309; owner approved 2026-12-04): a tagged file id once chosen, 0 by itself, -1 none.
- Shown: the chosen picture while still tagged and openable, else the first such picture, else the main picture of the first tagged product, else none; -1 shows none (`ws_task_cover_choice()`, pure). A picture is jpg, jpeg, png, gif, webp, avif by name; SVG is not.
- "Use as cover" stores the picture, or -1 when its menu shows it ticked; every screen sends the value itself (`PGWsTaskCover.choice()`, `restore`), never a press the store turns round (#17579). Only a tagged picture is taken: `ws_task_cover_check()`, shared with the API route.

## Can a cover be chosen from the card?
- Yes (BE1, BE2, owner 2026-12-11): the card's "⋯" and the task menu's "Select a cover…" / "Change the cover…" offer "Add" and "Select" (`workspace-board-card-menu.md`); a picture dropped on a channel Board card is added and becomes its cover, with "Undo" (`workspace-board-file-drop.md`). Both write as the drawer does: `ws_attach` (`ws_library_attach` for a file manager pick), `ws_task_save`, `ws_task_cover`.

## Where does the cover and the paper clip show?
- Channel Board and My Tasks' Board (#17353): the cover 16:9 across the card's top, its 320 px copy (`ws_file_thumb_url()`), read for all cards at once (`ws_task_covers_map()`).
- "Show covers" is a switch row at the foot of the Board's "Filter", on at first, kept per browser (`localStorage` `ws-board-covers`); hidden in the List view. Off, it also hides the cover of a task's card message in the conversation (`html.ws-covers-off`).
- The cover's margins, width and top corners read the card's `--ws-cb-pad-top`, `--ws-cb-pad-x`, `--ws-cb-radius` (`.ws-pane-board .ws-cb-card`).
- The paper clip with the count (`files_count` of `ws_tasks_list()`, one query for the list) on Board cards, List view and My Tasks rows; no picture in a list.
- The clip counts only tagged files that still have a row in `files` (`ws_task_files_count_map()`).
- A card's last line does not wrap; the due text ends in an ellipsis, under 260 px the steps' bar goes.

## Why does a picture's address end in `?v=`?
- `files.timestamp` (`pg_file_stamped_address()` in `ws_task_files_list()`): a canvas is tagged blank and drawn over later; by the bare address it stayed white (#23258).
- `ws_task_files_drawn()` moves the tagging tasks' `updated_at`: the open Board and task cards follow by `ws_sync`, the open drawer by its assistant part's poll (`watchDrawn()`), My Tasks' Board at its next load.
- Drawn in the second it was attached, both still go one up (`platform/panel-picture-change-stamp.md`).

## What does the API give?
- `GET /workspace/tasks/{id}` and the lists: `files` as objects with the message a token fetches each through, and `cover` (`file_id` or null for a product's picture, `url`, `chosen`), null when nothing shows. `POST /workspace/tasks/{id}/cover` chooses it: `api/workspace-task-files-cover-duplicate-api.md`. Adding one: `workspace-task-parts-assistants.md`.

Related: docs/memory/workspace/workspace-board-places.md, docs/memory/workspace/workspace-task-read-page.md, docs/memory/workspace/workspace-channel-board-look.md
