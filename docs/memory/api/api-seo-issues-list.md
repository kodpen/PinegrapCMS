---
name: api-seo-issues-list
description: GET /seo/issues holds what the panel shows: structure and link rows, then title, description and field checks; entity_type record, the m. cursor, which records are read
---

## What does the list hold? (PR #24297)
- First the `seo_issue` rows by id (structure and links), then the meta findings: the failed checks stored in `seo_analysis`, by kind, record and check, with `source` meta, `occurrences` 1 and the finding in words as `detail`.
- Symptom: the panel showed title and description findings on a product and `GET /seo/issues` had none, as it read `seo_issue` alone.
- `api_seo_meta_issues()` (`includes/api/seo.php`) reads the meta half for the list and for the `seo` block of `/pages`, `/products` and `/product-groups`, from the same stored analysis the panel draws; nothing is analysed by a read.
- Page speed checks are in neither the list nor the block: no write moves them.
- `stale` of a meta row is `seo_analysis_current` not 1; of a stored row the structure half's (`api-seo-block-stale.md`). The list keeps a stale row without its figure, the block leaves it out.

## Which records are read for the meta part?
- The pages of the panel's SEO summary (`pg_seo_pages_summary_rows()`): archived folders and the Recycle Bin out, pages not open to everyone in. Products and groups outside the Recycle Bin, while commerce is on. Scored ones only.

## What is entity_type record?
- A form record shown on a public record page (`visitors/seo-record-audit-rows.md`); `entity_id` is the submission's id. The filter takes it (`api_seo_issue_kinds()`; a test holds the schema's enum to it).
- `seo_record` keeps its meta problems as flags: each is told by the code of the page check that raises it (`api_seo_record_flag_codes()`), so `code=desc_present` finds all kinds.
- `name` is null and `url` carries the reference code alone: a title and an address name may be a visitor's words, and `read_report` tells this list as the team's own (`ws_outside_words_inside()`).

## How is it paged?
- A cursor of the second part is `m.` and the next place (kind, record, check); one without the mark goes on in the stored rows and then into the meta part.
- The SQL takes only rows whose JSON text holds a finding asked for (`api_seo_meta_pattern()`, tied by a test to what `pg_seo_evaluate_meta()` writes: keys in the order c, w, e, s). On 23,800 products: 1 ms for a page of 51, 130 ms for a code no product has.

Tests: `tests/api_seo_issues_list_test.php`. Related: api-seo-block-stale.md, workspace/workspace-ai-read-report.md, visitors/seo-issues-speed-hunt.md
