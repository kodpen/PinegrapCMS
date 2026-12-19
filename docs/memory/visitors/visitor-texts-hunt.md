---
name: visitor-texts-hunt
description: Hunt of the referring address and user agent list (visitor_texts): writer, readers, prune, Database Engine count; what was fixed, what read clean, what was left
module: visitor_texts
---

## What was read?
- `includes/fn/visitor_texts.php` whole, and the calls into it: `init_tracking()` in `includes/fn/seo.php`, the summary dimensions, the summarize-day query and the prune call in `includes/fn/visitor_retention.php`, the Database Engine card in `database_engine.php`.
- The readers that take its SQL: `view_visitor_report.php` (grouping, filter, detail list, CSV), `includes/fn/visitor_report.php`, `includes/fn/visitor_figures.php` (`pg_visitor_breakdown()`, GET /reports/visitors?by=device), `view_visitor.php`.

Related: docs/memory/visitors/visitor-texts-list.md

## What was fixed (PR #17028)?
- A Visitor Report filter whose value held `vt_agent.` or `vt_referer.` (say UTM Source is `vt_agent.x`) made `pg_visitor_text_joins()` add the list's join, as it looked for the alias anywhere in the SQL, the WHERE with the typed value included. Where the 2026.4.10 step could not add the number columns yet (a large MyISAM table) the join named a missing column and the report stopped on "Query failed."; with the list in use it was a needless join.
- The function now looks for the whole `COALESCE(<alias>.text_value, <table>.<column>)` that `pg_visitor_text_sql()` writes and adds nothing before the step (`$ready`, null asks `pg_visitor_texts_ready()`). Test: `tests/visitor_texts_test.php`.

## What read clean?
- Writer: cleaned once (`pg_visitor_text_clean()`: valid UTF-8, 255 characters by `mb_substr`, never mid-letter) and hashed of exactly that; an empty text is 0 with no query; per new visit one SELECT per text, an UPDATE only once a day per value; an UPDATE that changes no row (prune took it, or another visit refreshed it in the same second) falls to `INSERT IGNORE`, whose ignored row gives insert id 0 and is found by the re-read on the same connection (there is no replica connection).
- Case: the hash is binary, so "Mozilla" and "mozilla" are two values; the readers group under the case-insensitive collation, as before the list. Old rows (text in the row) and new rows read through `COALESCE`, so one value groups as one.
- Prune: a found value's `last_used` is within a day of the visit's start, the cut is two days before the oldest visit left, the DELETE checks `last_used` again; retention 0 keeps the oldest visit as the base; a clock moved back only raises `last_used`. A failed `MIN()` read stops the run (`db_value()` errors out) rather than pruning by now.
- Joins: the list's key is `text_id`, its other columns (`kind`, `text_hash`, `text_value`, `last_used`) meet no `visitors` column, so the unqualified columns of `view_visitor.php` and the summarize-day query stay unambiguous. Every reader of the two texts goes through `pg_visitor_text_sql()`; the screen names go through `h()`, the CSV through `pg_csv_formula_guard()`.
- Database Engine card: `null` before the step reads "Kept in each record".

## What was left, and why?
- An MD5 collision would name another text's row; making one takes a crafted user agent and changes only that visitor's own label, so no second check is paid on every visit.
- `COALESCE` mixes `visitor_texts.text_value` (utf8mb4_unicode_ci) with the `visitors` column; a site whose `visitors` table kept another utf8mb4 collation (the installer converts all tables to utf8mb4_unicode_ci) could meet "Illegal mix of collations". Not reproduced without a database.
