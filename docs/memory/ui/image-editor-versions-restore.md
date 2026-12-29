---
name: image-editor-versions-restore
description: Artifact Canvas Versions drawer's Restore and Delete version: what a restore writes (an animation's version stays an animation row), the drawer's Restored kind
module: image_editor
---

## What does Restore write?
- `restore {file_id, version_id}`: the version's bytes become the file (same id and name); for a still picture, canvas or photo a `restore` row copies its pixels and document; the editor then reads the file with action `open` and reopens from that answer with a fresh history; the restore answer is used only when that read fails; closing unsaved still hands the caller the file and the restored document, not discarded edits (`onSave`). A dirty editor asks once ("Discard changes and restore").
- Why the second read: the restore answer names no canvas (a canvas's document has no base row). Until the 2026-12-21 hunt a restored canvas opened as a flat picture, and its next Save wrote a photo over the canvas file.
- An animation's version (a row action `animation` wrote) is restored as an animation row again (`pg_file_versions_restore_row()`, pure): source `animation`, the format passed (so an MP4 or WebM is kept without a size), its member's `restored` naming the version; its words read over its scenes (`pg_picture_tr_saved(…, true)`, a PDF none). A `restore` row made the file read, open and translate as a still, and a video wrote no row (#16149's hunt).

- A restore adds a row unless the file already holds that version (`pg_file_versions_restore_adds()`, pure). The newest version restored after the file was changed outside the editor adds one too: before #18482 the outside picture stayed the newest row, so the file opened flat, without its layers.

## Does a presentation (.pptx) have versions in the drawer?
- Yes: `versions`, `restore` and `delete_version` take the file through `pg_image_editor_canvas_file()`, and a restored row keeps the format `pptx`. Its rows show no size and no Preview (`preview` false: it is no picture). Before #22922 the drawer said "This file cannot be opened in the Artifact Canvas.", though the question at a save's conflict promises that both versions can be restored.

## Which kind does the drawer show for it?
- `pg_file_versions_kind()`, pure: version 1 Original upload; a `restore` row, or an `animation` row whose member has `restored`, Restored from an earlier version; then redacted, else saved.

## What does Delete version do?
- Which versions `delete_version` refuses (version 1, the newest, a base row a kept save is drawn on): docs/memory/ui/image-editor-versions-delete.md. Restore and Delete version both need replace rights on the file.
- The drawer shows no Delete on the version the open document is drawn on (`mayDeleteVersion()`, `versionBase`): every save and copy renders from that row, and `pg_file_versions_before_save()` refuses a base that is gone, so the work could no longer be saved (2026-12-21 hunt).

## Where is it tested?
- `tests/image_editor_versions_test.php` (`test_image_editor_versions_restore_animation`): what a restore row writes for an animation, a video, a still, a base row, and the kind.
