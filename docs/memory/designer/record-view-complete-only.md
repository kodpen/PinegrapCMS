---
name: record-view-complete-only
description: A public record view shows Complete records: which views it holds, the one helper every reader of the state passes, what staff and the Preview still draw
module: widgets
---

## What is the rule?
- A public record view shows Complete records, with filters or without. Another record stands as one the filters keep out: the state `rows` of `pg_sw_record_filter_state()`, so everything that reads the state follows (`record-view-filters.md`) (confirmed 1, 2026-12-28).

## Which views does it not hold?
- `submitter_only`, `logged_in`, and a view with a filter on the viewer (`pg_sw_filters_compare_viewer()`): people read their own unfinished records there.
- An e-mail drawn for a record the server named and the API are unchanged. The classic form item view has the same rule, which also lets in the record's sender and whoever the page lets edit it: `core/classic-record-shown.md`.

## Where is it decided?
- `pg_sw_record_view_complete_only($cfg)` (pure; an access setting not known counts as public, as it is drawn). Every caller of `pg_sw_record_filter_state()` or `pg_sw_record_passes_filters()` gives it as the last argument: a test fails on one that does not.
- A query over records adds `pg_sw_record_view_complete_sql($cfg)`: the SEO pass's record, the canvas's newest and longest record. Lists, feeds, the sitemap and the site search ask `forms.complete = 1` themselves.
- `includes/record_files.php` has its copy, `pg_record_file_view_complete_only()`: a record's uploads open where the record shows. A test compares the two.

## What do staff see?
- Whoever may edit the record sees it on its page marked not live, and the Submitted Form screen offers "View on the page" (`record-view-staff-preview.md`).
- The Preview draws such a record when the operator chose it ("New post", a row of the "Content" tab, "Edit record"): `pg_preview_as_record_target()` checks the right and picks, `pg_sw_record_draw_complete_only()` leaves its choice alone. With nothing chosen it draws a Complete one.

Tests: `tests/record_view_filters_test.php`, `tests/record_files_test.php`.

Related: docs/memory/core/classic-record-shown.md, docs/memory/designer/record-view-filters.md, docs/memory/designer/record-view-staff-preview.md, docs/memory/designer/record-write-new-post.md
