---
name: erp-fiscal-year-setting
description: "Fiscal year starts on" in the ERP settings: the day and month a firm's fiscal year begins, where it is kept, the module that answers which year a date is in, what follows it and what does not yet
---

## Where is the day the fiscal year starts set?
- The card "Fiscal year" with the field "Fiscal year starts on", a day and a month: Site Settings › Accounting for who has Site Settings, the ERP Settings screen for a role 3 user with the ERP settings right. One card, `includes/erp/settings_cards.php`.
- Kept in the `config_text` row `erp_fiscal_year_start`, month times 100 plus day. No row, or a day that is in no year, reads as 101, 1 January.
- 29 February and days a month does not have are refused, each with its sentence; in the pane that refuses the whole save.
- A change writes a Site Log line with the old and the new day; the same day again writes nothing. PR #19858.
- The day in words (`erp_fiscal_year_start_text()`) is written as the reader's language writes it: "1. April", "1 de abril", "1 Nisan". The month comes first ("April 1") only on a month-first site in a language whose `date_format` in `pg_software_language_catalog()` is `month_day`; a Spanish panel on such a site read "abril 1" (#20390).

## Who answers which fiscal year a date is in?
- `includes/erp/fiscal_year.php` alone: the year a date is in, its first and last day, its name ("2026" from 1 January, else "2026-27"), the year before and after.
- `erp_fiscal_year_start()` is the one reader; `erp_fiscal_year_of($date, $start)` and `erp_fiscal_year($year, $start)` are pure and take the start. Tests: `erp_fiscal_year_test.php`.

## What follows the setting?
- The years of the reports and the start the reconciliation letter and the late payment fee propose: `erp-fiscal-year-periods.md`. The yearly document numbers: `erp-fiscal-year-numbers.md`. The card says so.
- The sentences are the `fiscal-year` intro of `pg_accounting_cards_help()`. Changing the day renumbers nothing stays true.

## Which places still count a calendar year?
- `tests/erp_fiscal_year_places_test.php` lists them all by file and function: the calendar year on purpose (quarters, the VAT report), the calendar year by law (e-Fatura threshold, the GİB number shape), the bounds of date fields, and no year at all. A new place fails it; a place that moved to the module is taken off the list.

## Why is no day proposed from the shop's country?
- No ERP country rule file read by the settings has a place for it: `includes/install/countries.php` holds currency and time zone for the install only. Firms of one country also differ, so the firm picks the day.

Related: docs/memory/plans/erp-fiscal-year-start.md, docs/memory/erp/erp-settings-cards.md
