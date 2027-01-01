---
name: api-seo-block-stale
description: A stored SEO analysis older than the record is told without score, count or finding: the seo block of products, groups and pages, /seo/issues, page and record scores; texts a read leaves out are named
---

## What does the API say of a stale analysis?
- `api_seo_block()` (`includes/api/seo.php`): the half that is stale gives null scores, no flags and no issues, and `note` says "Not analysed since the last change" or "Not analysed yet". `stale.meta` and `stale.structure` name the half.
- Symptom: a product whose full description was filled in after its analysis was told by Pinegrap AI as "empty, SEO 0 words". `read_site` (kind products, one id) runs `GET /products/{id}`, whose findings came from the old analysis, and that answer does not carry the description.
- Meta half: `seo_analysis_current` is not 1, or never scored. Structure half: `seo_struct_current` is not 1, or `seo_struct_checked_at` is before the record's own change time, as the structure pass finds what is due; no save sets a mark for it.
- The panel's lists and details go on showing the last score (`pg_seo_row_scored()`): a full refresh marks every record for some minutes.

## Where else does a score go out?
- `GET /seo/issues` (`read_report` seo_issues): a finding of a record changed since has `stale` true, `occurrences` null and no detail. It stays listed: the refresh would otherwise empty the list. The `a11y_` rows are another job's and are not marked.
- `GET /reports/pages` `seo_score` and a submission's `seo_score`: null while stale (`pg_seo_record_scores($ids, true)`).
- The flow source "Pages with SEO problems": `seo_problems` says only that it is not analysed since.
- "Description is empty" is the meta description's check; the API adds "(meta_description)" to its label.

## Which texts does a read leave out?
- `GET /products` carries no full_description, details, meta_description or keywords; `/products/{id}` carries them only with `include_texts` (`api-product-long-texts.md`). The routes' descriptions say so, and `read_site` says it in `left_out` (`ws_ai_reads_texts_left_out()`).
- `search_records` names in `left_out` the filled fields too long for its list; `read_record` and `GET` of a record for Claude name in `shortened` what was cut at 2,000 characters.

Tests: `tests/api_seo_block_stale_test.php`, `tests/workspace_ai_change_fields_test.php`. Related: api-catalogue-writes.md, workspace/workspace-ai-read-site.md, visitors/seo-record-pass.md
