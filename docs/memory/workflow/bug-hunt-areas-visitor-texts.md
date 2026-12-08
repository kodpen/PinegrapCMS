---
name: bug-hunt-areas-visitor-texts
description: Hunt of the visit's referring address and browser kept once in visitor_texts: what was read (writer, race, prune, readers, escaping), the referrer link fixed on Visit Details, what was read clean
module: visitor_texts
---

## What was read?
- `includes/fn/visitor_texts.php` whole: `pg_visitor_text_clean()`, `pg_visitor_text_id()` (find, day refresh, `INSERT IGNORE`, re-read), `pg_visitor_text_sql()` / `pg_visitor_text_joins()`, `pg_visitor_texts_prune()` and its moment, the count for Database Engine.
- Callers: `init_tracking()` in `includes/fn/seo.php` (both texts, the fallback to the row's columns), Visit Details (`view_visitor.php`), the visitor report's URL and Device grouping, filter and CSV (`view_visitor_report.php`, `includes/fn/visitor_report.php`), the daily summary and `pg_visitor_breakdown()`, `GET /reports/visitors?by=device`, the report chart's JSON and script.

## What was fixed?
- Visit Details › Referral Information › URL linked the referring address through `escape_url()`. An app's referrer (`android-app://com.google.android.gm/`, a Gmail link on Android) gave `href=""`, so a click opened Visit Details itself again in a new tab. A path (`/pinegrap/view_users.php`) or `//host`, which a visitor can send as Referer and `init_tracking()` keeps (its host differs from the site's), became a link into the panel or to any host.
- `pg_visitor_referer_html()` (visitor_texts.php): '-' for none, the text cut at 100 characters, a link only for `http(s)://host…` with no space or backslash, `rel="noopener noreferrer"`, everything else plain escaped text. The Host Name link got the same `rel`. Test: `tests/visitor_texts_test.php`.

## What was read clean, and why?
- Two visits adding the same text: `INSERT IGNORE` on `uk_text`; the loser gets insert id 0 (no row copied) and re-reads the winner's row in a new statement.
- A stale value refreshed at the moment the prune removes it: an UPDATE touching no row inserts it again; the prune's DELETE re-checks `last_used`, so a refreshed value stays. A value fresher than a day is never in the prune's range (the moment is at least two days back).
- Case: the hash is binary, so `Mozilla` and `mozilla` are two values; the report groups them together through the column's case-insensitive collation and its lower-cased group key, as before the list.
- Empty text: number 0, no row; the COALESCE reads the row's empty column. Old rows (number 0, text in the row) read their own column everywhere.
- Escaping: the report's group names go through `h()` and the chart through `JSON_HEX_TAG` and `textContent`; the CSV through `pg_csv_formula_guard()`.

## What was left?
- Nothing found in the area.

Related: docs/memory/visitors/visitor-texts-list.md, docs/memory/workflow/bug-hunt.md
