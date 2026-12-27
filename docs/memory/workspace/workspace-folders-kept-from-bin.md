---
name: workspace-folders-kept-from-bin
description: The folders the Workspace keeps files in (Workspace, Notes, a channel's, a note's) are not binned or deleted; one already in the Recycle Bin is taken out when a file is written
---

## What was the symptom?
- With a channel's or a note's folder in the Recycle Bin, new files of the conversation were written into it and deleted for good when the bin was emptied (#18197).

## Which folders are refused?
- `config.ws_folder_id`, `config.ws_notes_folder_id`, `ws_channels.folder_id` and `ws_notes.folder_id` (`pg_recycle_workspace_folder_ids()`, `includes/explorer/recycle_bin.php`). Direct messages and talks with an assistant are channels; an archived channel keeps its row, so its folder too.
- Deleting a channel or a note deletes its row: its folder may be binned from then on, by who may open the files in it (`platform/deleted-place-keeps-file-rule.md`).
- A folder that holds such a folder, at any depth, is refused as a whole and the message names the topmost ones, three at most.
- The files in these folders are deleted as any other.

## Which paths ask?
- All ask `pg_recycle_workspace_refusal($folder_id)`; the rule is `pg_recycle_workspace_folder_refusal()` (pure).
- File Manager: the move to the bin and the delete window's check (`handle_recycle.php`), and `pg_recycle_hard_delete_item()`, so Empty Recycle Bin and the daily purge keep such a folder that is in the bin. In a selection only that folder is refused and the answer is `partial`.
- External API: `DELETE /folders/{id}` answers 409 `system_folder_protected`, in a dry run too. Assistant: a proposed folder delete is refused when proposed and when applied.
- It reads the whole `folder` table: `pg_explorer_folder_map()` leaves out the folders the person is not shown. The refusal does not name those: it says the Workspace keeps files in a folder inside it.

## What happens with a folder that is in the bin?
- `ws_channel_folder_id()` and `ws_note_folder_id()` do not answer it to a reader and restore nothing. `ws_folder_place()` tells `live`, `bin` (itself or by a folder above it) or `gone`, read afresh.
- When a file is written, `ws_folder_take_out()` takes it out: to the folder it came from, else to its home (the top folder, the Workspace folder, the Notes folder). The Workspace folder goes first and brings what is in it.
- An ordinary folder in the bin that holds a channel's folder stays there; only the channel's folder leaves it.
- The number stays, because the File Manager hides a folder by its number. The Site Log gets one line per folder taken out.
- If it cannot be taken out the file is refused with the reason (`ws_folder_fault()`); it is never written into the bin, and no second folder is made.
- A folder whose row is gone is made anew.

## Do rights and names follow while it is in the bin?
- Rights do: `ws_channel_folder_access()` and `ws_note_folder_sync()` read the stored number, so who left does not find the folder open when it comes back.
- A channel renamed meanwhile does not rename its folder: the name is parked. It comes back under the old name.

Tests: `tests/workspace_folder_bin_test.php`.

Related: docs/memory/ui/explorer-live-theme-refusal.md, docs/memory/workspace/workspace-root-folder.md
