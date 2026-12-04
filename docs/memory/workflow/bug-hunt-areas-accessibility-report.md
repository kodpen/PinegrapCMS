---
name: bug-hunt-areas-accessibility-report
description: Bug hunt of the accessibility report (seo_a11y_job.php, includes/fn/a11y.php, view_accessibility.php, its PDF and the statement), 2026-12-04: faults fixed, the issue opened, what read clean
---

## What was the area?
- The nightly pass `seo_a11y_job.php`, the checks and readers in `includes/fn/a11y.php`, `view_accessibility.php` with its PDF, the statement (`includes/fn/widgets_accessibility.php`), the registry rows, `GET /seo/issues?category=a11y`. The designer's Accessibility view was hunted before (`bug-hunt-accessibility-view.md`).

## What did it fix?
- A designed pop-up's headings (in a `<template>`) were read as the page's next level: "h2 → h4" listed on pages whose pop-up starts at h4.
- `<noscript>` content was read: a tracking pixel there listed as an image without alt.
- Contrast judged text sized in rem as small: 1.5rem text at 3.5:1 listed although large text needs 3:1.
- Target size ignored a larger inline min-width or min-height.
- A page moved to the Recycle Bin, made private or archived stayed in the checklist, findings, PDF and statement until the next full pass ended.
- The PDF's findings table ran past the page edge with a long page name or image address, cutting off Times and Example.
- What each does now: `platform/accessibility-report.md`, `platform/accessibility-report-check-rules.md`.

## What was opened as an issue?
- #13219: `GET /seo/issues?category=a11y` still lists the findings of pages the report no longer covers (the SEO readers are held by the record-pages plan).

## What read clean?
- The pass's resume: the place and counts are written after every page, a finished pass clears the place, only a finished pass records its run; Check Pages Now resumes at the job's place.
- Editor-measured rows survive the nightly pass and are cleared by a save and by the end-of-pass delete.
- Names from aria-labelledby, a visually hidden span or an svg title; generic link text with Turkish letters; Turkish letters in the PDF (DejaVu Sans); the screen's empty and not-checked states; managers only for the screen, PDF and statement.
