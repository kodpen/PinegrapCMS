---
name: erp-accountant-tabs
description: Accounting › Accountant (erp_accountant.php): the period in the head with Build the pack, the tabs Summary, Packs, Settings, and the Summary figures from erp_accountant_screen_summary()
---

## How is the screen put together?
- Menu and title "Accountant" (was "Accountant pack"), list width (`pg-measure-list`). Toolbar: the period at the left, the one filled button "Build the pack" at the right; its dialog asks only "With the documents" and builds the period shown.
- The period: a select of the last eighteen months, last month first, "From - to" its last choice (shows two dates and Show). A month opens at once. The tab and the period stay in the address (`tab`, `month` or `range=dates&from&to`); every action goes back to its tab with the period kept.
- Tabs (`pg-seg` links): Summary, Packs, Settings. Settings only for whoever may change ERP settings and is not read-only; the read-only accountant sees Summary and Packs, with no Send link button.
- Sales and Purchases tabs come in step AC2 (`plans/erp-accountant-screen-steps.md`); "The accountant" Settings row in AC3.

## What does Summary show?
- `erp_accountant_screen_summary($summary, ['net_withholding' => …])` (`includes/erp/accountant.php`, pure, `tests/erp_accountant_screen_test.php`) over `erp_accountant_collect()`'s summary: a card a kind the pack's Summary sheet has (sales, sales returns, purchases, returns to suppliers, expenses only when the expenses are there), its document count, then Taxable Amount, VAT, a second tax when any card has one, Total.
- Under them a VAT card: calculated, the withheld VAT on sales only when the rule takes it off, deductible (expense VAT included), the difference under a hairline, a quiet "VAT report" link with the same period.
- One help line: base currency, cancelled documents left out, how many were cancelled. No document and none cancelled: "No document in this period."
- `collect` runs with `cash => $can_cash`, the pack's till-sheet rule; the figures need no till.

## What are Packs and Settings?
- Packs: the pack table (`pg-report-table` in a `pg-report-frame`) with Download and Send link; no pack yet is the list's empty state. Send link and the one-time link dialog as before.
- Settings: folded rows (`pg_settings_fold()`, `includes/settings/fold.php` behind `PG_SETTINGS_ENTRY`): "Monthly, by itself" (e-mail, the two switches; pill On/Off) and "Period lock" (pill Locked/Open). A refused e-mail or lock date opens its row.

Related: docs/memory/plans/erp-accountant-screen.md, docs/memory/erp/erp-accountant-pack.md, docs/memory/ui/screen-composition-rules.md
