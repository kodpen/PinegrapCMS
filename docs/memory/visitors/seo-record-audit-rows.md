---
name: seo-record-audit-rows
description: Where a record's SEO audit is stored (seo_record, kind record in seo_issue and seo_link, step 11.0.311) and what clears it when the record is deleted for good
module: seo_record
---

## Where are a record's SEO scores stored?
- In `seo_record`, one row per audited record: `submitted_form_id` (primary key), `page_id` (the record page it was audited on) and the score columns `page` has (`seo_score`, `seo_flags`, `seo_checked_at`, `seo_meta_score`, `seo_struct_score`, `seo_struct_current`, `seo_struct_checked_at`, `seo_link_score`, `seo_speed_score`), index `idx_seo_score`.
- A side table, not columns on `forms`: `forms` holds every submission, contact forms included (architect's shape, `workflow/decisions-made-product-158.md`).
- Its findings are `seo_issue` rows with `entity_type = 'record'`, its links `seo_link` rows with `from_type = 'record'`; a link to a record is `to_type = 'record'`. The id is the submitted form's id.
- Migration `upgrade_2026_11_0_seo_record()`, label 11.0.311: widens each enum from the shape it reads, then makes the table. A second run finds all five in place.

## Who writes and reads it?
- The structure job's pass writes it (`seo-record-pass.md`); the screens and the API read it (`seo-record-screens.md`).
- `seo_struct_checked_at` is the audit's time (the queue's), `seo_checked_at` the score's: 0 while the record page has not rendered the record, so no score shows. Each audit sets it to 0 before the render (`pg_seo_record_audit_start_sql()`, pure), so a record whose render now fails shows no score rather than an earlier one (#13847).

## What clears it?
- `pg_seo_record_delete($form_ids)` (`includes/fn/seo_record.php`) deletes the `seo_record` row, the record's `seo_issue` rows and its `seo_link` rows in both directions; every statement names the kind, so a page or product with the same id keeps its rows. Statements from the pure `pg_seo_record_delete_sql()` (`tests/seo_record_test.php`).
- Called by `pg_submitted_form_delete()` (panel, API, list's bulk delete, collection rows), `pg_import_unwrite_record()` and the personal data erasure (entry `seo_record`, its write `_pg_privacy_erase_apply_seo_record()`; inventory line in `privacy_inventory.php`).
- Does nothing before the step ran (no `seo_record`). A record in the recycle bin keeps its rows, as a page does.

## What do backup and reinstall do with it?
- The backup dumps it with its rows, as `seo_issue` and `seo_link` (`pg_backup_rowless_tables()` comment); `get_tables()` lists it, so a reinstall or restore drops it.

Related: docs/memory/visitors/seo-record-screens.md, docs/memory/visitors/record-pages-measured-today.md
