---
name: file-manager-artifacts
description: Plan (owner 2026-12-24, poll 481): the File Manager's Artifacts view of what was made in the Artifact Canvas: pictures, animations, videos, presentations; steps AV1-AV4
priority: 6
---

## Why?
- Owner (2026-12-24): record, the column and what counts as an artifact in the decision record schema part 106 (`workflow/decisions-made-schema-106.md`).
- Read first: `ui/image-editor-versions.md`, `ui/image-editor-animation-save.md`, `ui/image-editor-presentation-save.md`, `ui/explorer-grid-tiles.md`, `ui/explorer-narrow-screens.md`.

## What holds for every step?
- The mark is set where a version row is written, by one pure function over the document; nothing else decides what an artifact is.
- A file is an artifact while its newest version carries the mark. The Recycle Bin is left out; a role-3 user sees what Files shows them.
- Its kind comes from the file's format: a .pptx is a presentation, an MP4 or WebM a video, a GIF, an APNG or a moving WebP an animation, anything else a picture.

## How is the screen put together?
- Left pane: a quick row "Artifacts" with the Artifact Canvas's icon (`ui/design-canvas-icon.md`) after Pictures and before Pages; address `view_folders.php?view=artifacts`; the same row in the side list of `includes/fn/explorer_side.php`.
- The view is the all-files mode with the filter `artifacts`: tiles as in Pictures, the list view as in Files, newest change first, the view's own search, the same selection and bulk actions.
- Under the toolbar a row of chips with counts: All, Pictures, Animations, Videos, Presentations. A chip with nothing is not drawn.
- A tile carries a small badge of its kind in a corner. The same badge marks an artifact in Files, Pictures and a folder, so it is known everywhere.
- Opening (double click, Enter): the file opens in the Artifact Canvas with its layers. The file window stays in the context menu and the details pane, which says "Made in the Artifact Canvas" with the count of versions.
- The New menu lists the canvas's doors first here ("New image", "New presentation"), saved into the folder the person picks as today.
- Empty: "Nothing made in the Artifact Canvas yet." with the two doors as buttons. On a phone the chips scroll sideways in one row.

## Which steps are there? (claim as `[plan:file-manager-artifacts] AV1 — …`)
The plan's holder marks lines `free`; a line without the word waits. The schema step takes its number at its last merge of development.

- AV1 (S) `free`: the column and index in the creating step, the catch-up step, `baseline.sql`; the pure function with red tests first (a blank canvas, a presentation, an animation, a photo with a text, a cropped photo, a redacted save); the writer sets the mark; existing rows marked once in batches. Run twice on both kinds of database.
- AV2 (M) after AV1: the view, its chips and counts, the badge in every view, opening, the New menu, the empty state, the tour's step. Screen check, 390 px too.
- AV3 (S) after AV1: the API and MCP: the files list takes `artifact` and a kind, a file answers `artifact` with its kind; both assistants find a person's artifacts by it.
- AV4 (S) after all, by the architect: `ui/explorer-artifacts-view.md`, the user-docs note, this plan deleted.

## What is not in the plan?
- The Workspace's files and a channel's canvas cards; an Artifacts filter in the file picker; a folder of its own for artifacts (they stay where they were saved).

Related: docs/memory/ui/image-editor-versions.md, docs/memory/ui/explorer-grid-tiles.md, docs/memory/release/open-version-creates-last-shape.md
