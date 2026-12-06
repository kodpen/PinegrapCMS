---
name: bug-hunt-areas-oss-report
description: Bug hunt of area 78 (2026-12-04): the One-Stop Shop Report and the EU VAT rate change notice; two faults fixed in #13349, what read clean
---

## Which area was hunted?
- Area 78: includes/fn/tax_oss_report.php, oss_report.php, includes/fn/tax_eu_rates.php and their tests. The earlier hunt of the same files: `bug-hunt-areas-tax-automatic.md`.

## What did #13349 fix?
- A line without a stored rate got the rate its tax stands for with the quantity as slack, so a cheap line in quantity read 5.5% as 6% (FR) or 25.5% as 26% (FI) and one rate showed as two rows. Now the member state's listed rate is tried first (`pg_oss_line_rate()`).
- A line whose product was deleted after the sale was reported as a service; a line with a recipient is now goods (`pg_oss_line_goods()`).

## What read clean, or is decided?
- The period bounds follow the site's time zone (init.php sets TIMEZONE). The base's minor unit as a hundredth, refunds and corrections left out: decided in `commerce/tax-oss-report.md`.
- The notice title's rates (`format_tax_rate()`, digits and a dot) parse back; `pg_eu_vat_rate_changes()` with a removed row or a moved start day tells the rate on the changed day.

## What was left?
- A marketplace import stores `pg_tax_line_rate()` with the quantity as slack and no country, so the same 5.5% to 6% reading can be stored as its `tax_rate`; the import knows no member state's list rate to prefer.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/tax-oss-report.md
