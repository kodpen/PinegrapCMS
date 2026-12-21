---
name: image-editor-versions-delete
description: Artifact Canvas Versions drawer's Delete version: which versions cannot be deleted (the original, the newest, a base row a kept save is drawn on), the rule shared with the retention
module: image_editor
---

## Which versions cannot be deleted?
- Version 1 (Original upload), the newest one, and a base row (`doc_json = ''`) whose `version_no` is the `source.base` of any kept save of the file, not only of the newest.
- `pg_file_versions_bases()` (pure) names those base rows; the retention (`pg_file_versions_pruned()`, over its last ten rows) and Delete version (over all rows) both ask it, so the rule is written once.
- Action `versions` answers `delete: false` for such a row, so the drawer draws no Delete on it. Action `delete_version` refuses it with the reason, for a drawer listed before the later save was made.
- The base can be deleted once every save drawn on it is gone.

## Why?
- A save's document opens on its base's pixels (`pg_file_versions_open_state()`). With the base gone the file opened as flat pixels and its texts were no longer layers; an editor open on that base could no longer save (#17427, PR #17454).

## Where is it tested?
- `tests/image_editor_version_base_delete_test.php`: both actions run on a fake table.

Related: docs/memory/ui/image-editor-versions.md, docs/memory/ui/image-editor-versions-restore.md
