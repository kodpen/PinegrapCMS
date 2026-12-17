---
name: image-editor-versions-restore
description: Artifact Canvas Versions drawer's Restore and Delete version: what a restore writes (an animation's version stays an animation row), the drawer's Restored kind
module: image_editor
---

## What does Restore write?
- `restore {file_id, version_id}`: the version's bytes become the file (same id and name); for a still picture, canvas or photo a `restore` row copies its pixels and document; the editor reopens from the answer with a fresh history; closing unsaved still hands the caller the file and the restored document, not discarded edits (`onSave`). A dirty editor asks once ("Discard changes and restore").
- An animation's version (a row action `animation` wrote) is restored as an animation row again (`pg_file_versions_restore_row()`, pure): source `animation`, the format passed (so an MP4 or WebM is kept without a size), its member's `restored` naming the version; its words read over its scenes (`pg_picture_tr_saved(…, true)`, a PDF none). A `restore` row made the file read, open and translate as a still, and a video wrote no row (#16149's hunt).

## Which kind does the drawer show for it?
- `pg_file_versions_kind()`, pure: version 1 Original upload; a `restore` row, or an `animation` row whose member has `restored`, Restored from an earlier version; then redacted, else saved.

## What does Delete version do?
- `delete_version`: never version 1 or the newest. Both need replace rights on the file.

## Where is it tested?
- `tests/image_editor_versions_test.php` (`test_image_editor_versions_restore_animation`): what a restore row writes for an animation, a video, a still, a base row, and the kind.
