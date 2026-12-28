---
name: explorer-artifacts-list
description: The File Manager's Artifacts view and its badge: the one file that says which files are artifacts, their kind and count (the API reads it too), and the speed figures
module: explorer_artifacts, explorer_side
---

## Who says which file is an artifact, and of what kind?
- `includes/fn/explorer_artifacts.php`, loaded with `require_once` by whoever asks; never on the general load. The screen and the API read the same one.
- `pg_artifacts_where_sql($column, $kind)` is the list's condition (the kind is optional), `pg_artifact_kinds_of($ids)` the kinds of one page, `pg_artifacts_map()` every artifact with its kind and count of versions in one query, `pg_artifact_kind($format, $source)` the pure kind, `pg_artifact_counts($kinds)` the chips' counts.
- A file is an artifact while its newest version carries `artifact = 1`, never `<> 0` ([[image-editor-artifact-mark]]). An older marked version under a newer unmarked one does not count.
- And while `files.size` is that version's size: a file rotated, optimized, resized or written over outside the canvas gets no version, opens flat and leaves the view, its badge, the count and the API (#22595; before, it stayed listed and opened with no layers). Every canvas save writes both sizes, so a new way of saving must too.
- A PDF of a canvas's scenes (`source` animation) is a picture, not an animation (#22595).
- `pg_artifacts_ready()` is false without the column (the upgrade was not run): the row is not drawn, the address opens Files.

## What does the list send?
- `explorer_list` with `view_mode: all_files`, `file_filter: artifacts`: the all-files query with one more condition, so the rights, the Recycle Bin and private folders are those of Files. `artifact_counts` is counted over the rows sent, never by a query of its own.
- Every file row has `artifact` (the kind or an empty text) and `artifact_versions`, from the map read once a request. The badge never asks for one tile. The packer sends the two columns nearly free ([[explorer-long-list-answer]]).

## How does the screen keep the chosen chip?
- `&kind=picture|animation|video|presentation` in the address (`artifactKindQuery()`); an unknown one is All. Chips filter in the browser. The view opens newest first and gives the other views their own order back.
- Double click and Enter go through `itemCanvasDoor()` to the doors that were there, and for a PDF the canvas saved (`itemCanvasPdf()`) to the canvas too (`openImageEditorFor()`, `openVideoCanvasFor()`, `openDesignCanvasFor()`) and only where `can_edit`; the server asks its right again.
- The strip of chips scrolls sideways, so it needs `flex: 0 0 auto`: an `overflow-x` child of a column flex box is squeezed.

## What are the figures?
- 100,206 files, 20,000 with versions, 1,000 artifacts (PHP 8.6, MariaDB 10.11): the map 17 ms, MySQL 8.0.46 18 ms, by `idx_artifact` and `idx_file_version`, no filesort; no index is missing.
- Before and after: Files 3.7 and 3.6 s, 8.8 and 7.8 MB; Pictures 1.86 and 1.92 s; a folder of 5,000 0.62 and 0.65 s; one query more each. Artifacts 0.45 s, 77 KB.

Tests: `tests/explorer_artifacts_test.php`, `explorer_long_listing_test.php`.

Related: docs/memory/ui/image-editor-artifact-mark.md, docs/memory/ui/explorer-grid-tiles.md, docs/memory/api/api-file-artifacts.md
