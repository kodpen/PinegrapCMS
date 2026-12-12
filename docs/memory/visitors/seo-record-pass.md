---
name: seo-record-pass
description: SEO pass over public records (blog posts, collections): which records, the order in the budget, the stale mark on save, the four-group score, the clean-up
---

## Which records are audited?
- Exactly those sitemap.xml lists under their own address, of any form (the screens follow, `seo-record-screen-forms.md`) (`sitemap-listed-pages.md`): `get_sitemap_info($records)` hands them back by id with the record page that shows them, so the rule is one. A record behind a sign-in, on a noindex page or in a viewer-filtered list is never audited.
- Each is rendered at its own address on its record page as a signed-out visitor: a designed page through `?r=<reference code>`, a legacy form item view with the record as its `form_id` property. A legacy record page with submitter security on is not rendered.

## Who runs it, and in what order?
- `pg_seo_record_pass()` (`includes/fn/seo_record.php`), from `pg_seo_analyze_batch()` (`seo_structure.php`): the structure job (`seo_analyze_job.php`) and the Pages screen's button, after the pages and the catalog, inside the same time budget.
- Order (`pg_seo_record_queue()`, pure): never audited first, then the most viewed (record views in the impact window, `visitor_content_hourly` item type `form`), then the oldest audit, the id last. Due: never audited, stale, or audited before the full refresh (`SEO_ANALYZE_FULL_REFRESH_DAYS`, 7 days).
- Records left over make the job due again in a minute; the batch's remaining count includes them.
- Search audits' Run now (HTML structure) marks `seo_record` rows stale too (`pg_search_audits_structure_tables()`, #13473).

## When is an audit stale?
- `pg_seo_record_stale()`: the record was saved in or after the audit's second (`forms.last_modified_timestamp`, moved by every save: Edit Submitted Form, the API, list edits, the editor's record edit, the Workspace), or `seo_struct_current` is 0. As a page's `page_timestamp`, so no save path needs to know the pass.

## How is the score made?
- `pg_seo_record_audit()`: structure findings of the rendered document and its links, stored with kind `record`; the meta half from the head's title and meta description (`pg_seo_record_entity()`: slug = address name, no keyword check); speed of the record page (every request to it shows a record; `perf_stats` has no record kind); `pg_seo_compose()` with all four groups (`designer/seo-score-live-check-parity.md`).
- Not yet: the title and description uniqueness checks see no other record (titles are known only once rendered), and a link to a record resolves to its page, not to kind `record`, so no record is judged orphan.
- The score job (`seo_score_job.php`) only recomposes records whose record page's speed moved (`pg_seo_record_recompose()`); a record is never scored without its render.

## How does the link graph read record links?
- A record's links count as incoming links of the pages they reach, never as a step of the click path (`pg_seo_build_link_graph()`, `seo_links.php`). They are counted per page in SQL, since every record repeats its page's menu (about 128 `seo_link` rows a record).
- Both graph reads compare `CONCAT(to_type)` / `CONCAT(from_type)` so MariaDB scans the table: following `idx_to` for most rows took 85 s with 10,000 records, the scan 1.4 s (#13280).

## How long does a pass take?
- Sandbox, 10,000 legacy blog records: 130 to 170 ms a record, almost all of it the record page's own render; a full pass took 28 minutes, about 14 runs of the 120 s budget. A pass with nothing due takes 0.7 s (#13280).

## What does a record no longer public lose?
- On the next pass `pg_seo_record_clean()` deletes the `seo_record` row, findings and links (`pg_seo_record_delete()`, `seo-record-audit-rows.md`) of every stored record the sitemap no longer lists (`pg_seo_record_departed()`, pure).
- The accessibility pass (`seo_a11y_job.php`) does not walk records.

Related: docs/memory/visitors/seo-record-audit-rows.md, docs/memory/visitors/sitemap-listed-pages.md, docs/memory/visitors/seo-record-screens.md
