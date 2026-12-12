---
name: seo-record-screen-forms
description: Which forms' records show their SEO audit on Edit Submitted Form and Submitted Forms: content forms and every form whose records the site map lists (#15055)
module: seo_record
---

## Which forms show a record's SEO card and score column?
- A content form (blog form, collection: `pg_form_content_page_ids()`) and every form whose records the site map lists, a staff directory too (`pg_seo_record_listed_forms()`). Any other form shows none.
- Decided per form by `pg_seo_record_screen_forms()` and `pg_seo_record_screen_every()` (pure, `includes/fn/seo_record.php`), read through `pg_seo_record_screen_shows()`.
- Edit Submitted Form: the card when the record's form shows it. Submitted Forms: the column when every narrowed form (the form pick, or a page pick) shows it, so the dashboard SEO health card's Records link opens a list with the column.

## How does a screen know the site map lists a form's records?
- A form counts as listed once a record of it has a `seo_record` row: the pass keeps rows of exactly the records sitemap.xml lists (`seo-record-pass.md`), and building the site map is too slow for a screen.
- So a form newly put in the site map shows the card and column after its first pass; a content form shows them at once.

## Why widen the screens rather than narrow the pass?
- Architect (2026-12-12): widen the screens, never narrow the pass. Owner decision `workflow/decisions-made-product-158.md`: every record with a public record page is audited, its edit screen gets the SEO panel and its list the score column.
- Symptom fixed by #15055: a staff directory's records were audited and counted on the dashboard ("Records 17"), but neither its list nor its edit screen showed their score.
- The reply wait still leaves content forms only (`record-pages-measured-today.md`).

## How is it tested?
- `tests/seo_record_screens_test.php`: a listed form gets the card, a form neither content nor listed none, the column needs every narrowed form.

Related: docs/memory/visitors/seo-record-screens.md, docs/memory/visitors/seo-record-pass.md, docs/memory/visitors/record-pages-measured-today.md
