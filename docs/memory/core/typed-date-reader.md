---
name: typed-date-reader
description: How a typed date is read (pg_typed_date()): 01/08 in the site's order, dots day first, 13/08, two-digit years, Arabic digits; who reads with it; the answer says the month in words
module: typed_date
---

## Which day is 01/08 when a person types it?
- The site's order (Site Settings > General > Date and Time, `DATE_FORMAT`): 8 January on a month-first site, 1 August on a day-first one. `includes/fn/typed_date.php` is the one reader; the order is an argument, so it is pure.
- Before, the `/` commands, the task fields and the API's date fields read day first on every site, while a Data table's filter and the invoice search followed the site: a US shop that typed 01/08 got 1 August in a task and 8 January in a table, without a word.

## What are the rules?
- Year first is always read: `2027-01-08`, `2027/01/08`, `2027.01.08.` (Hungary, Japan). With dots two digits each: `2026.11.1` is a version.
- A slash, or a dash beside a four-digit year, is read in the site's order. A dot is day first on every site.
- A value that fits only one order is taken in it: `13/08` on a month-first site is 13 August. With dots only when the year has four digits (`12.31.2026`): `1.30` or `2.15.26` in a task's title is a price or a version, no date. `7/24` and `24/7` are never turned round: they mean round the clock.
- Two days of a range are read in one order: `30/12-2/1` on a month-first site is 30 December to 2 January (`pg_typed_date_pair_order()`).
- A dash without a four-digit year separates nothing: `15.12-18.12` is a range in the commands.
- A two-digit year is 20xx, in this reader alone. Three digits are no year.
- Digits of other scripts (Arabic-Indic, Persian, full width) become 0-9 first, direction marks are dropped.

## Who reads with it?
- `ws_parse_date_word()`, `ws_parse_date_pair()`, `ws_parse_date_range_word()` (`commands.php`): every `/` command, an agent's `/wake`, a `date` argument of an app's command, a meeting note's Due column.
- `ws_date_or_null()` (`tasks.php`): the date fields of tasks, plans, time entries, follow-ups, repeats, holidays and of their API routes. Null for empty, false for no date, else the date, as before; a day without a year stays false there.
- `ws_wtable_query_screen_value()` (a Data table's filter) and `erp_invoice_search_date()` (search of invoices and quotes). Cells keep their stored values.
- Not here: a file's cells (`import-cell-reader.md`: one file has one order, so nothing is read the other way round) and the doors that take `Y-m-d` alone and refuse the rest.

## How does a person see which day was read?
- The answer says the month in words, in the reader's language: `ws_day_words()` ("Fri 8 Jan 2027") in the line under a command, in what the command writes, in the wake's sentence, in the answer of an app's command and in the tag under a Data table's filter. In digits it would be as unclear as what was typed.

## Why has a person no date order of their own?
- Left out on purpose. Architect (2026-12-24): the site has one setting and everybody on it reads its lists in that order; a second one per person would make the same `01/08` in one channel two days. The month in words is the check.

## What changed for an API caller?
- The documented form of a date field is ISO and stays so. A slash date sent to one was day first on every site; on a month-first site it is now the site's order.

Tests: `tests/typed_date_test.php`.

Related: docs/memory/workspace/workspace-command-leap-day.md, docs/memory/core/import-cell-reader.md, docs/memory/ui/short-dates-site-order.md
