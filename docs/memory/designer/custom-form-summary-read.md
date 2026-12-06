---
name: custom-form-summary-read
description: The read behind a form's answers summary (pg_form_summary()): shapes by field kind, the list's filters and folder rule, the queries and their time on 100,000 submissions
module: form_summary
---

## What does it answer?
- `pg_form_summary($user, $page_id)` in `includes/fn/form_summary.php` (loaded with `require_once`): `submissions` (complete ones in the list's period and filters) and `fields`, one entry per field in `sort_order`.
- An entry has `id`, `name`, `label` (cut at 120), `title`, `kind`, `shape`, `answers`, and by shape: `number` → `values` (1..N, none skipped), `average` (two places, null with none), `scale`; `choice` → `options` (`value`, `label`, `count`, `share` 0..1, `option`); `text` → `latest` (`form_id`, `submitted`, `text`, five, cut at 500); `count` → nothing more.
- No entry: an `information` row, an `office_use_only` (staff only) field. A designed form's hidden input has no mark on its row, so it still gets one.

## How is a field's shape chosen?
- `pg_form_summary_shape(pg_cf_field_kind($field))`: a rating is `number`; a pick list, radio group, check box is `choice`; a text box, text area, e-mail is `text`; the rest (date, time, file, signature) `count`.
- A kind with no shape yet falls to its control's, as `pg_cf_field_kind()` answers the type for a kind it does not know. Each field step adds its kind's shape here with a test (`tests/form_summary_test.php`).
- A choice's bars: most first, the form's option order on a tie, a stored value that is no option (removed later) as its own bar after the options with the same count.

## Which rows are counted?
- The list's FROM and WHERE (`pg_submitted_form_list_filter()`): period, filters, search, and the folder rule of a role-3 viewer, plus `forms.complete = '1'` and `forms.page_id = ?`. A status filter "Incomplete" gives an empty summary.
- An answer is a `form_data` row with `data <> ''` or a `file_id`. A count is `COUNT(DISTINCT forms.id)`, so check boxes count a submission once per field.
- A rating outside its scale (a stored 9 on 1..5) is in no bar and not in `answers`.

## Which queries run?
- Fields, the submission total, the options (when a choice is listed), one answers query for the fields not counted by their values (text, count, check boxes, a multiple pick list), one grouped query per number or choice field, one `LIMIT 5` query per answered text field.
- A field with one answer a submission (a rating, a radio group, a single pick list) takes `answers` from the sum of its values. With no submission nothing over `form_data` runs.
- The database is reached through `$deps['run']`, so the tests record every query over a fake.

## How long does it take?
- MariaDB, the default dump's MyISAM tables, a form with 5 fields, 100,000 submissions (95,000 complete), 550,000 `form_data` rows: 1.6 s for the whole period, 0.7 s for the last 30 days (42,000). The time is the reading of the answer rows, about 0.2 s a field per 100,000.

Related: docs/memory/ui/form-summary-drawing.md, docs/memory/data/filter-on-form-data-rows.md, docs/memory/plans/forms-stronger-steps-3.md
