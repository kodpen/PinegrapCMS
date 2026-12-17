---
name: image-editor-hunt
description: Image editor bug hunt (2026-12-17): Workspace files closed to staff who do not read them, Files lists without the Workspace folder, content swap audited; what read clean
module: image_editor
---

## Which area and files?
- `image_editor_api.php`, `pg_image_editor_api()` and its actions in `includes/fn/image_editor.php`, `image_editor_edit.php`, the loader `pg_image_editor_includes()`, the client's open and save in `assets/js/pg_image_editor.js` and `pg_image_editor_versions.js`, and what a save touches (versions, files row, derivatives, object storage, page cache). Hunted in `[iş] Bug hunt — image editor` (#16119).

## What was fixed?
- A file of a Workspace channel's or note's folder: the editor's gates (`pg_image_editor_file()`, `_canvas_file()`, `_svg_file()`, `_animation_open()`, `_action_animation()`) asked only `check_edit_access()`, which staff pass for every folder.
- So a manager outside a private channel, mailbox room, direct message or note read its pictures (open, versions, base, an SVG's text) and could write over them, where `get_file.php` answers 404.
- `pg_image_editor_workspace_closed()` now asks the verdicts `get_file.php` asks (`workspace/workspace-file-address-gate.md`) and the notes lock (`ws_note_lock_folder_closed()`); a refusal reads "Sorry, we could not find the file."
- It is listed in the guards `tests/workspace_mail_room_hidden_test.php` and `tests/workspace_note_lock_readers_test.php`.
- Picture from Files, Import's SVG list, the sound list and the video list (`sticker_files`, `sound_files`, `video_files`) left out only the Recycle Bin, so staff saw the names of every conversation's files. They leave out the Workspace folder and every folder below it now (`pg_image_editor_closed_folder_ids()`), as the File Manager's lists do. Reopening a project's clips (`pg_image_editor_doc_media_fresh()`) still asks the bin only.
- Action content (a page picture's copy put in place of the original in a product, page region, header or footer) wrote no audit line and no activity log entry; both are written now ("picture (…) was put in place of (…) from the Artifact Canvas").
- Tests: `tests/image_editor_workspace_file_test.php`.

## What read clean?
- The form token on the JSON body (`hash_equals` with the session's), POST only, one-value keys that arrive as lists dropped, the action name pattern; the chat attachment gate in `image_editor_api.php`.
- `file_name` and `../`: a name is only looked up in `files`; copies take `prepare_file_name()` + `get_unique_name()` + `pg_upload_name_blocked()`; temporary files are written beside the file and renamed.
- Recycle Bin, ERP documents, design files (replace for roles 0-1 only), animated files (replace refused, copy takes the first frame), TIFF refused, SVG through `pg_svg_sanitize()`.
- Sizes: output, extend and artboard capped at 8000 px, the engine's memory ceiling, layers 500, scenes 50, pictures 50; EXIF orientation handled by the engine (`image-derivatives-hunt.md`).
- After a save: the address is stamped (`?v=`), derivatives are keyed on mtime and size, an object-stored file is written locally and reconciled, a signed-in POST clears the page cache; the second save after a replace is drawn on the kept version, not twice.
- `image_editor_edit.php`: the name goes only into the fragment, `rawurlencode()`d, behind a fixed path; no open redirect.

## What was left?
- Two copies saved in the same second may pick the same unique name (`get_unique_name()` then write).

Related: docs/memory/ui/image-editor-overview.md, docs/memory/workspace/workspace-file-address-gate.md
