---
name: record-pages-measured-steps-2
description: Steps RP4 to RP6 of plan record-pages-measured: the SEO tables take records, the pass audits each public record, the SEO panel and score column on the record screens
---

## Where is the plan?
- `record-pages-measured.md`. Its holder, the architect, marks lines `free`. RP1 to RP3: `record-pages-measured-steps.md`. Schema approved: `workflow/decisions-made-product-158.md` (poll 21).

## Which steps?
- RP4 (S, `free`) The SEO tables take records: a migration step in the open version, with the idempotent helpers, rerun twice.
  - `seo_issue.entity_type`, `seo_link.from_type` and `seo_link.to_type` get the value `record`.
  - New table `seo_record`: `submitted_form_id` (primary key), `page_id` (the record page it was audited on), and the score columns `page` has: `seo_score`, `seo_flags`, `seo_checked_at`, `seo_meta_score`, `seo_struct_score`, `seo_struct_current`, `seo_struct_checked_at`, `seo_link_score`, `seo_speed_score`; an index on `seo_score`.
  - A record deleted for good loses its `seo_record`, `seo_issue` and `seo_link` rows; the backup and the privacy erase know the table.
  - The PR body names the `[SCHEME]` item. No reader yet.

- RP5 (M, `free`) The pass audits each public record. After RP4.
  - The SEO jobs (`seo_analyze_job.php`, `seo_score_job.php`, `seo_links.php`, `seo_structure.php`) walk the records the sitemap lists, each at its own address on its record page.
  - The score is `pg_seo_compose()` with all four groups, as a page's (`designer/seo-score-live-check-parity.md`); issues and links are written with kind `record`.
  - Resumable inside the jobs' time budget: never-audited records first, then the most viewed, then the oldest audit. Saving a record marks its audit stale.
  - A record that is no longer public loses its rows on the next pass. The accessibility pass is not widened here.
  - The PR states the time of a pass over 10,000 records. Test: the selection order, the stale mark, the clean-up.

- RP6 (M, `free`) The SEO screens show records. After RP5 and RP3.
  - Edit Submitted Form of a content form's record: the SEO panel as `edit_page.php` has it (score, the four groups, the issue list, "Run again"), loaded by `get_seo_analysis.php` for a record; absent on other forms.
  - Submitted Forms narrowed to a content form: the SEO score column of the Pages list (`ui/list-table-layout.md`), a click opening the details panel (`ui/list-seo-details.md`).
  - Dashboard SEO health card: records count in the average, with a row "Records" beside the Pages filters, linking to the list.
  - Visitors "Pages and Google": a record's row shows its score, linked to its edit screen.
  - API: a record read carries `seo_score`; `check_api_schema.php` stays clean.
  - Screen check: the panel, the list and the card. Closes the plan (`record-pages-measured.md`, "How does it close?").

Related: docs/memory/plans/record-pages-measured.md, docs/memory/plans/record-pages-measured-steps.md
