---
name: deleted-place-keeps-file-rule
description: Who may open a file once its note, channel or other record is deleted: the note's author and an administrator; how the folder and the author are told, which doors ask
module: file_open
---

## Who opens a file whose note, channel or record is deleted?
- Architect (2026-12-25): deleting a record never widens who can open its files. The file keeps to the note's author and a role-0 administrator, and to an administrator alone where the author cannot be told. The people it was shared with lose it with the note.
- A file that lay in an ordinary folder and was only put into a note keeps that folder's rule: it never moved.
- `pg_file_open()` answers it (reason `left`; `bin` in the Recycle Bin), with 404 at the address.

## How is such a folder told?
- By its place: it lies right in the Workspace's or the Notes folder (`config.ws_folder_id`, `ws_notes_folder_id`) and no `ws_channels` or `ws_notes` row names it (`pg_file_open_left()`). Folders below it follow. Nothing is stored, so what running sites already hold follows too.
- A folder made by hand right in the Workspace folder is read the same way: an administrator's alone, unless it has an access type of its own other than private. In the Notes folder no access type opens it.
- As only the place tells it, the folder is moved only by who may open its files (`pg_folder_left_refused()`: File Manager, external API), and its files as a conversation's are (`pg_files_held_ids()`).

## How is the author told?
- Deleting a note leaves its author's right on the folder with the end date 9999-12-31 (`PG_FILE_AUTHOR_KEPT`, `ws_note_folder_keep_author()`), for staff too; everybody else's view right goes. Only when the author read the note until then (a channel's note: a member of the channel) and while they are in the team.
- Saving a staff account keeps that right (`pg_user_form_save_access()`); an administrator can take a user's away on Edit User.
- Administrator alone: a note deleted before 2026.11.0, a channel, a direct message, a talk with an assistant.

## Which records leave nothing behind?
- A team chat, an order, a submitted form, a comment, an erased volunteer and an erased person's own notes (`core/erasure-own-notes-profile.md`) delete their own files. A discussion's file lies in its channel's folder and keeps the channel's rule. An ERP document carries its rule itself. An attachment from before the channel folders opens to nobody without its message.

## What do the lists show?
- The File Manager lists the file by name, with no picture, player, description, Open, Download or Edit for who may not open it (`pg_explorer_left_files_closed()`). The site search, the public list of the API and MCP (`pg_files_public_sql()`) and og:image leave it out.

Tests: `tests/file_open_left_test.php`.

Related: platform/left-folder-rights.md, platform/binned-file-keeps-its-rule.md, workspace/workspace-file-address-gate.md, workspace/workspace-folders-kept-from-bin.md
