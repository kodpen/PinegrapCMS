---
name: erp-fiscal-year-setting
description: "Fiscal year starts on" in the ERP settings: the day and month a firm's fiscal year begins, where it is kept, the module that answers which year a date is in, what follows it and what does not yet
---

## Where is the day the fiscal year starts set?
- The card "Fiscal year" with the field "Fiscal year starts on", a day and a month: Site Settings › Accounting for who has Site Settings, the ERP Settings screen for a role 3 user with the ERP settings right. One card, `includes/erp/settings_cards.php`.
- Kept in the `config_text` row `erp_fiscal_year_start`, month times 100 plus day. No row, or a day that is in no year, reads as 101, 1 January.
- 29 February and days a month does not have are refused, each with its sentence; in the pane that refuses the whole save.
- A change writes a Site Log line with the old and the new day; the same day again writes nothing. The day in words follows the site's date order (`erp_fiscal_year_start_text()`). PR #19858.

## Who answers which fiscal year a date is in?
- `includes/erp/fiscal_year.php` alone: the year a date is in, its first and last day, its name ("2026" from 1 January, else "2026-27"), the year before and after.
- `erp_fiscal_year_start()` is the one reader; `erp_fiscal_year_of($date, $start)` and `erp_fiscal_year($year, $start)` are pure and take the start. Tests: `erp_fiscal_year_test.php`.

## What follows the setting?
- Nothing yet: reports, the reconciliation letter, the late payment fee and the yearly document numbers count the year from 1 January. The card says so.
- The sentences are the `fiscal-year` intro of `pg_accounting_cards_help()`. The step that moves the periods takes "Reports" out of the line, and the reports, the letter and the fee out of the longer text; the step that moves the numbers takes out "document numbers". Changing the day renumbers nothing stays true.

## Which places still count a calendar year?
- `tests/erp_fiscal_year_places_test.php` lists them all by file and function: periods, numbers, the calendar year by law (e-Fatura threshold), the bounds of date fields, and no year at all. A new place fails it; a place that moved to the module is taken off the list.

## Why is no day proposed from the shop's country?
- No ERP country rule file read by the settings has a place for it: `includes/install/countries.php` holds currency and time zone for the install only. Firms of one country also differ, so the firm picks the day.

Related: docs/memory/plans/erp-fiscal-year-start.md, docs/memory/erp/erp-settings-cards.md
