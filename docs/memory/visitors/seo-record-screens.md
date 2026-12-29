---
name: seo-record-screens
description: Where a record's SEO audit shows in the panel: the Edit Submitted Form SEO card, the Submitted Forms score column, the dashboard SEO health card, Visitors "Pages and Google", seo_score in the API
module: seo_record
---

## Which screens show a record's SEO audit?
- Records of a content form and of every form whose records the site map lists (`seo-record-screen-forms.md`); any other form shows none.
- Scores: `seo_record` (`seo-record-audit-rows.md`), written by the pass. Plan `record-pages-measured`, step RP6.

## What does Edit Submitted Form show?
- A "Search Engine Optimization" card in the status column after Summary: `pg_seo_record_panel()` (`includes/fn/seo_record.php`), the shared `pg_seo_render_checklist()` with the score bar, the four group rows, the Content & Meta lines, the HTML Structure issue list and the run button.
- No score yet: a line saying the record gets one once it is public on its record page and in the site map, with the same button; a `render_failed` finding names the error instead (`pg_seo_record_unscored_note()`).

## Why are the meta lines flags, not checks?
- `seo_record` stores no analysis JSON; the meta checks are known only while the record page renders. `pg_seo_record_analysis()` (pure) turns the stored group scores into the analysis's groups and each meta flag (title/description missing, long, short, filler, non-ASCII name) into a `record_flag` line without points; none set is one passing line "The title and description pass every check.". A line without `w` prints no points figure.

## Which button runs it again?
- "Analyze HTML" only: `get_seo_analysis.php?type=record&action=structure` calls `pg_seo_record_run()`, which audits the record now if `get_sitemap_info()` lists it (the pass's `pg_seo_record_audit()` with its record page's speed).
- A record it no longer lists loses its stored audit, as on the next pass (`pg_seo_record_run_step()`, #15047); the answer then carries a dash bar. "Refresh score" is left out for a record: its score is made only by the render.
- `get_seo_analysis.php` for a record answers the checklist only, behind the edit screen's gate (manager or above, or `manage_forms` with edit access to the form's folder), with the badge and bar templates (`pg_seo_render_fresh_indicators()` takes `record`).

## What does the Submitted Forms list show?
- Narrowed (the form pick or a page pick) to forms that all show it (`pg_seo_record_screen_shows()`), an SEO column after Custom Form: `pg_list_table_seo_column('seo_record.seo_score')` and `pg_list_table_seo_cell('record', …)`, a LEFT JOIN of `seo_record`; a click loads the analysis into the Details panel (`ui/list-seo-details.md`); the screen prints `pg_seo_render_run_script()` then. Sorts in the driver; the kept sort of the screen does not name it.

## What does the dashboard SEO health card count?
- The average is over the scored pages and the scored records (`pg_seo_site_score()`, also the SEO score tile's); the line under it reads "average score of N pages and records" while a record is scored.
- A row "Records" after the Pages filters, the count of scored records, linking to Submitted Forms narrowed to their forms (`pg_form_pages_list_url()`: every filter set, from the oldest change on).

## What does Visitors "Pages and Google" show?
- A record's row shows the record's own score (`pg_visitor_pages_with_record_scores()`, scores read in one query by `pg_seo_record_scores()`), linked to `edit_submitted_form.php?id=…`; never the drawing page's score. `GET /reports/pages` carries the same score.

## What does the API give?
- `FormSubmission.seo_score` (integer or null) on `GET /forms/{id}/submissions/{submission_id}`, the listing and every answer built by `api_form_submission_present()`.

## How is it tested?
- `tests/seo_record_screens_test.php`: the analysis, the flag lines, the list link, the Visitors record score.

Related: docs/memory/visitors/seo-record-pass.md, docs/memory/visitors/seo-record-audit-rows.md, docs/memory/ui/dashboard-v2-seo-card.md, docs/memory/visitors/visitors-pages.md
