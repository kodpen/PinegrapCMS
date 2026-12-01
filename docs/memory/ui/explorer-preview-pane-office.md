---
name: explorer-preview-pane-office
description: File Manager side preview pane draws Word, Excel, .ods, .xls, .pptx and .csv files with the Quick Look view (PR #12601, issue #12592); its Details table sits under its heading
---

## What does the side pane show for an Office file?
- `renderPreview()` in `view_folders.php` gives every type `isOfficePreviewType()` accepts a box (`data-role="preview-office"`, 280 px high like the pane's PDF frame) that `loadOfficePreview()` fills from `explorer_office_preview`: the same view as Quick Look, view only. A file the server cannot read shows the server's reason in the box.
- Before PR #12601 the pane knew images, PDF, video and audio only, so a .docx or .xlsx the product itself made showed "No preview is available for this item." (issue #12592).
- The 390 px Details sheet (`explorer-narrow-screens.md`) is the same pane and shows the same box.

## Why does the Details table have no top margin?
- The global `.table` top margin (3rem) parted the "Details" heading from its rows; `#explorer_preview_pane h6 + .table` sets it to 0.

Related: docs/memory/platform/office-files.md, docs/memory/ui/explorer-search-state.md
