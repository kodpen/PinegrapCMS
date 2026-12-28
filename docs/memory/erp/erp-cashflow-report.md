---
name: erp-cashflow-report
description: ERP cash flow report: transfers excluded in all-till view, opening balance rule, period slice keys, payment-method labels, toolbar and tr.json traps.
---

## What are the cash flow report's rules? (phase 5, no schema change)
Files `includes/erp/cashflow.php`, `erp_cashflow.php` (gate `'cash'`); entry from the ERP menu (`USER_MANAGE_ERP_CASH` block) and the `erp_cash.php` toolbar.
- Transfers are not flow: in the all-tills view `doc_type = 'transfer'` is excluded (`erp_cashflow_scope_sql()`); in a single till and in the by-till table it is included. A transfer between two currencies leaves its exchange difference, a figure of its own that moves the balance (`erp_cashflow_build()`, `erp-transfer-two-currencies.md`). The sum of till closings = period closing; if that equality breaks, the rule was violated somewhere.
- The period's length is calendar days (`date_diff`), never seconds / 86400: that came up a day short across a daylight saving change.
- By till hides a passive till only when it neither moved in the period nor holds anything (`erp_cashflow_till_listed()`): one holding money is in the opening, so the closings add up.
- Opening = `opening_balance` of the home-currency tills + the sum of `amount_base` before the period, transfers included; a foreign-currency till's opening column is NOT added (the `erp_aging_cash_total()` rule). The `balance` cache is not used.
- Slice keys must be identical on both sides: day `doc_date` ↔ `Y-m-d`; week `YEARWEEK(doc_date, 3)` ↔ `date('oW')` (ISO, Monday); month `DATE_FORMAT '%Y-%m'` ↔ `date('Y-m')`. PHP walks the period day by day so empty slices exist too. Week start via `strtotime('YYYYWwwD')`.
- The Period select shows the quick range that was picked: in the first month of the fiscal year "This month" and "This year" are the same days, and the last match won, so a picked "This month" read "This year" (`erp_cashflow_quick_range_shown()`, #22555). Dates alone take the first match.
- Payment method labels are the same five members as in `erp_receipt.php` (cheque included, 4.54); if the `erp_cash_payment_methods()` list changes, change both.

## What UI and translation traps exist on this screen?
- Several `form-control`s inside `.pg-toolbar`: `w-auto` on the fields, or the 100% width of `form-control` throws every field onto its own line. The form wraps (`flex-wrap row-gap-2`) with each label in one `d-inline-flex` span with its field (`ui/report-screen-controls.md`).
- Existing `tr.json` entries do not fit as screen labels: `From` → "Şundan", `To` → "Şuna", `Net` → "KDV Hariç", `Method` → "Metod". Use `Start` / `End` / `Net change` / a separate key. Check existing translations before writing a new key.
- Other ERP traps: docs/memory/erp/erp-translation-traps.md.

## Why do the method cards stack up to 1536 px?
- The two cards in the "by payment method" row are `2xl:col-8` / `2xl:col-4`. With `xl:` the five-column table (435 px) got a 373 px card at 1280 px and scrolled inside it (#4529, from #4440).

Related: docs/memory/erp/erp-aging-and-due-date.md
