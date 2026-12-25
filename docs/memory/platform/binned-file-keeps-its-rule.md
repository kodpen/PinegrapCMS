---
name: binned-file-keeps-its-rule
description: Who may open a file in the Recycle Bin: the rule of the place it came from, deleting it gives nobody a right; how the place is found, the strictest case, who restores it and where to
module: file_open
---

## Who opens a file in the Recycle Bin?
- Architect (2026-12-25): it keeps the rule of the place it came from. Whoever could open it there opens it. Neither the bin nor deleting the file gives anybody a right, an administrator included.
- `pg_file_open()` answers it (`platform/file-copy-chat-attachments.md`), so every door that asks that function follows. A note's, a channel's and a direct message's file open for their readers; an ordinary folder's for staff and for who may edit that folder.
- What a file belongs to beside its folder (ERP document, team chat, product form, volunteer) and a closed notes lock ask their own question too. Names are judged unparked, without `pgbin_<id>_`.
- The bin stays offline for visitors: a view right on an ordinary folder opens nothing while the file is there (`core/recycle-bin-offline.md`).

## How is the place found?
- `pg_file_open_bin_place()` (pure): the file's own `recycle_bin` row names its folder; a file inside a thrown away folder is still in that folder, whose row names the parent. A folder on the way that is in the bin by now is followed the same way. Two queries for a whole list, two more when a Workspace folder is among them, none when no file lies in the bin.

## What if the place cannot be told?
- No row, an empty or missing `original_parent_id`, a break on the way up, or a conversation's or note's folder whose channel or note was deleted: only a role-0 administrator opens it, and a deleted note's author ([[deleted-place-keeps-file-rule]]); reason `bin`, get_file.php answers 404.

## Who restores or moves it?
- Somebody who may not open it puts it back only where it came from, by Restore or by a drag there. To another folder, the top folder included (its own is in the bin), only somebody who may open it. With the place gone nobody else restores it. A folder is held to the same for the files in it (`pg_explorer_bin_unread()`, `pg_explorer_bin_unread_refusal()`).
- A direct message's file goes back to its folder even for staff who do not see that folder; the bin calls it "A folder you cannot open". A folder or page from there stays, as before.
- Deleting it for good and the clean-up by age ask nothing new.

## What does the bin's list show?
- A file the person may not open keeps its name, size and dates; no picture, player, description, download or Open (`closed` in the row): "You may not open this file."

## Who may delete such a file?
- The API's delete and the Workspace's proposal refuse a conversation's or note's file to who may not open it, as the File Manager does (`pg_files_held_ids()`).

Tests: `tests/file_open_bin_test.php`.

Related: platform/deleted-place-keeps-file-rule.md, platform/file-copy-chat-attachments.md, core/recycle-bin-offline.md, core/explorer-restore-notes.md
