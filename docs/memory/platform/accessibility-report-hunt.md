---
name: accessibility-report-hunt
description: Bug hunt in the accessibility report checks (includes/fn/a11y.php) and the readers of their findings: what was fixed, what read clean, what was left
module: a11y
---

## What did the hunt of 2026-12-18 cover?
- `includes/fn/a11y.php` (every `a11y_` check, the pass, the report readers), `view_accessibility.php`, `GET /seo/issues?category=a11y` and the other readers of `a11y_` rows.
- PR #16242. The rules themselves: `accessibility-report-check-rules.md`.

## What was fixed?
- Muted autoplaying audio was flagged as sound.
- An inline svg `<title>` passed a page with no title.
- An empty label (`<label for>` or wrapping only its field) counted as a label; the designer's reader agrees now.
- Contrast: size and weight above the colours' element were not read (large text held to 4.5:1); a `background-image` between text and colour was measured; links and buttons were measured with an ancestor's inline colour they never take.
- The dashboard's Accessibility issues tile counted findings of pages binned, made private or archived. `pg_a11y_pages()` now loads `seo.php` and `seo_structure.php` itself: the scope's page types come from `pg_seo_renderable_page_types()`, and a reader outside the report covered no page.
- An h1 to h6 with another role (presentation, tab) made a heading skip.

## What read clean?
- Findings kept out of the SEO score and SEO readers (`pg_seo_load_issues()`, flag map, `GET /seo/issues` without `category=a11y`); the report's and the API's page scope; one row per code per page (editor rows count beside them by design, `designer/editor-a11y-measurements.md`); the pass's resume, time budget and end-of-pass delete; alpha, 4- and 8-digit hex and percent rgb are skipped, never measured wrong; finding labels go through `lang()`.

## What was left?
- Named colours other than white and black, `transparent` and `currentColor` skip the text (missed, never wrong). `visibility:hidden` is not read as hidden. A role="heading" without aria-level is not judged (the reader assumes level 2).
