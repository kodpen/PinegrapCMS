---
name: bug-hunt-areas-document-family-slides
description: Bug hunt of a .pptx drawn as slides in the preview (DF1 measure, DF2 Slides tab) on 2026-12-04: what it fixed, what read clean, what was left
---

## What was the area?
- The Slides tab of a .pptx preview (`platform/office-pptx-slides-preview.md`): `includes/fn/office_pptx_slides.php`, the picture door of `explorer_office_preview` and `ws_file_office`, `renderSlides()` in `pg_office_view.js`. DF1 (`platform/office-pptx-slides-measure.md`) added no code. The scene strip, Present's bar and the .pptx save were read by earlier hunts and left alone.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/office-pptx-slides-preview.md
