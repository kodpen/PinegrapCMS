---
name: record-pages-measured-hunt
description: Bug hunt of the record SEO audit and its screens (2026-12-11, #15047): faults fixed, the issue opened, what read clean
module: seo_record
---

## What did the hunt cover?
- The record SEO pass and its rows (`includes/fn/seo_record.php`), `get_seo_analysis.php?type=record`, and on a sandbox at 1,440 and 390 px, light and dark: Edit Submitted Form's SEO card, the Submitted Forms SEO column and Details panel, the dashboard SEO health card, Visitors "Pages and Google", the form's Schema Type row.
- States: no record public (sitemap off), 17 public records of two forms, the longest title, a record left incomplete after its audit, a record whose last render failed.

## What was fixed?
- Analyze HTML on a record no longer public (made private, incomplete, behind a sign-in) kept its earlier score on every screen until the next pass: it now deletes the stored audit (`pg_seo_record_run_step()`); `seo-record-screens.md`.
- A public record whose record page failed to render read "gets its SEO score once it is public", though it is: the card now names the render error (`pg_seo_record_unscored_note()`).

## What was left as an issue?
- #15055: the pass audits every record the site map lists, a legacy form list's records too (a staff directory), and the dashboard counts them, while the edit card and list column show content forms only. Needs the architect's choice.

## What read clean?
- The pass's queue, stale rule, clean-up of departed records, the audit start that zeroes the score, the recompose on speed; the dashboard's average and link; the Visitors record rows (title wraps, record score, dash when none); the Details panel; the Schema Type row. No PHP notice or script error on any of them; no horizontal page scroll at 390 px.

Related: docs/memory/visitors/seo-record-pass.md, docs/memory/visitors/seo-record-screens.md
