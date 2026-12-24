---
name: erp-fiscal-year-setting
description: "Fiscal year starts on" in the ERP settings: the day and month a firm's fiscal year begins, where it is kept, the module that answers which year a date is in, what follows it and what does not yet
---

## Where is the day the fiscal year starts set?
- The card "Fiscal year" with the field "Fiscal year starts on", a day and a month: Site Settings › Accounting for who has Site Settings, the ERP Settings screen for a role 3 user with the ERP settings right. One card, `includes/erp/settings_cards.php`.
- Kept in the `config_text` row `erp_fiscal_year_start`, month times 100 plus day. No row, or a day that is in no year, reads as 101, 1 January.
- 29 February and days a month does not have are refused.

## Who answers which fiscal year a date is in?
- `includes/erp/fiscal_year.php` alone: the year a date is in, its first and last day, its name ("2026" from 1 January, else "2026-27"), the year before and after.
- Tested at 1 January and at other starts, over leap years.

Related: docs/memory/plans/erp-fiscal-year-start.md, docs/memory/erp/erp-settings-cards.md
