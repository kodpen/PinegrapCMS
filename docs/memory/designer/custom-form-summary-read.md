---
name: custom-form-summary-read
description: The read behind a form's answers summary (pg_form_summary()): shapes by kind, a form name on several pages, the list's filters, the queries and their time
module: form_summary
---

## What does it answer?
- `pg_form_summary($user, $page_ids)` in `includes/fn/form_summary.php` (loaded with `require_once`): one page or a form name's pages; `submissions` (complete ones in the list's period and filters) and `fields`, one entry per question in `sort_order`. Built by FA1 and FA2 (#13947).
- An entry has `id`, `ids`, `name`, `label` (cut at 120), `title`, `kind`, `shape`, `answers`. By shape: `number` → `values`, `average` (two places, null with none), `scale`, `from`, `look` (star, heart, number); `choice` → `options` (`value`, `label`, `count`, `share`, `option`, `other`), `other_latest`.
- `table` → `columns`, `rows` (`label`, `answers`, `counts`); `ranking` → `ranks` (`label`, `average`, `count`); `text` → `latest` (five, cut at 500; a rich-text answer as plain words, `pg_form_summary_answer_text()`); `count` → nothing more.
- No entry: an `information` row, an `office_use_only` (staff only) field. A hidden input still gets one.

## How is a field's shape chosen?
- `pg_form_summary_shape(pg_cf_field_kind($field))`: rating and scale `number` (a value per number of `pg_cf_kind_numbers()`); pick list, radio group, check boxes, picture `choice`; `table`; `ranking`; text box, text area, e-mail `text`; the rest (date, time, file, signature) `count`.
- A choice's bars: most first, the form's option order on a tie, a stored value that is no option (removed later) as its own bar after the options with the same count. With `rules.other` every "<label>" and "<label>: <text>" answer is one bar.
- A Reference, product or page answer is named by title (`pg_form_summary_reference_labels()`, #19067); `value` stays the code, shown behind a shared title.
- A table's rows (kind `table`, one field each) are folded into one entry at the first row's place (`pg_form_summary_tables()`): title from "Table · Row" (`pg_form_summary_table_title()`, also from a label cut at 255), cut at 120, columns in the form's order, answers the submissions that answered any row.
- A ranking's average place: each stored order counted once per submission (`pg_form_summary_ranking()`), a line that is no option left out, unplaced options last.

## How is a form name on several pages one summary?
- `pg_form_summary_merge()`: the first page's fields, then other pages' new names (trimmed, without case); a namesake's id joins `ids`, a field without a name stays its own (as the export, `ui/forms-list-by-name.md`). The first field's kind decides.
- Every query over one field takes `form_data.form_field_id IN (ids)` (`pg_form_summary_for_fields()`); the base takes `forms.page_id IN (pages)`.

## Which rows are counted?
- The list's FROM and WHERE (`pg_submitted_form_list_filter()`): period, filters, search, and the folder rule of a role-3 viewer, plus `forms.complete = '1'` and the pages. A status filter "Incomplete" gives an empty summary.
- Values and rankings group by exact text (`CAST(… AS BINARY)`): a renamed option's old spelling is its own bar (#14056).
- An answer is a `form_data` row with `data <> ''` or a `file_id`. A count is `COUNT(DISTINCT forms.id)`, so check boxes count a submission once per field.
- A number outside its rating or scale (9 on 1..5) is in no bar and not in `answers`.

## Which queries run?
- Fields, total, options, one answers query for the fields not counted by their values (text, count, check boxes, multiple pick list), one grouped query per number, choice, table row or ranking, one `LIMIT 5` per answered text and per "Other" (`LIKE '<label>: %'`), one per table of two rows or more.
- With no submission nothing over `form_data` runs.

## How long does it take?
- MariaDB, 5 fields, 100,000 submissions: 1.6 s for the whole period, 0.7 s for 30 days; about 0.2 s a field.

Related: docs/memory/ui/form-summary-tab.md, docs/memory/data/filter-on-form-data-rows.md, docs/memory/designer/custom-form-surveys.md
