---
name: image-editor-artifact-mark
description: file_versions.artifact, the mark of a version made in the Artifact Canvas: which document counts, who sets it, how the rows there before got theirs
module: image_editor, file_version_rows
---

## Which version is marked as made in the Artifact Canvas?
- `file_versions.artifact` is 1 for a save whose document is a canvas of its own (blank, an assistant's design, a design file's page, a presentation), an animation or a video, or a photo with at least one layer (`workflow/decisions-made-schema-106.md`).
- It stays 0 for a photo with only crop, turns, adjustments, a filter or a frame, for a redacted save and for a row without a document (a base row, a page of an agent, a document that cannot be read).
- Redactions and areas erased or adjusted are kept among the layers but change the photo's own pixels (`redact`, `erase`, `adjust`). Rule: alone they do not make a photo an artifact; with a text, a shape or another layer beside them they do.
- A file is an artifact while its newest version carries the mark.
- Rule for every reader: AV2 and AV3 ask for `artifact = 1`, never `<> 0`. While an update is paused, rows read and found to be no artifact hold 2 (below).

## Who sets it?
- `pg_file_version_artifact()` (pure) decides, `pg_file_version_insert()` writes the row with it: `includes/fn/file_version_rows.php`, loaded by the functions that write a version, not by `functions.php`.
- Every version goes through it: `pg_file_versions_add()` (editor, API, MCP, agents' canvases, restore, copies) and `ws_page_version_add()` (an agent's page). A second INSERT into the table fails `tests/file_version_artifact_test.php`, whose documents are what the editor saved on a test site.
- A copy made in the File Manager (Paste, Duplicate, a folder's copy) gets the original's newest version and the base row its layers lie on, numbered from 1: `pg_file_versions_copy()` (#22595; before, the copy was a flat file). Not for a file that is no artifact, was changed outside the canvas or was redacted; older versions stay with the original.
- The later writes to `doc_json` only take off a `picture` mark, so the row's mark stays right.
- Between the new files and the upgrade the column may be missing: the row is written without it and the upgrade marks it.

## How did the rows there before get theirs?
- Step `upgrade_2026_11_0_file_version_artifact()` (11.0.426) reads one document at a time and writes the marks of 200 ids at once. When the pass's time is spent it sets the rows read and found to be no artifact to 2 and pauses, so the next pass reads only what is still 0; the last pass puts 2 back to 0. Run again it marks nothing new.
- Measured on MariaDB 10.11 and MySQL 8.4: 2,000 rows with real documents 0.2 s; 300 more of 1 MB, the most a save keeps, about 5 s with 26 MB of memory over the software's own.

Related: docs/memory/ui/image-editor-versions.md, docs/memory/workflow/decisions-made-schema-106.md
