---
name: erp-late-fee
description: ERP late payment fee (10.61): the rate setting, the pure day-by-day calculation, what lowers what is owed, draft-only writing, late_fee_through so no day is charged twice, the API.
---

## How is the fee set and worked out? (`includes/erp/late_fee.php`, 2026.4.10 step 10.61)
- Terms from config, not constants: `erp_late_fee_settings()` reads `erp_late_fee_rate` (percent a month, 0 = off, at most `ERP_LATE_FEE_MAX_RATE` 50, which catches a yearly rate typed in) and `erp_late_fee_tax_rate` (the fee line's tax rate; null = the account's own zone rate). Set on the "Late payment fee" card: Site Settings › Accounting (`#pgset-late-fee`) for role < 3, `erp_settings.php` only for role 3 (`erp-settings-cards.md`).
- `erp_late_fee_for_invoice($total, $due_date, $reductions, $after, $as_of, $rate)` is pure: day by day from the day after the due date (or after the last day already charged) on what is still owed; each payment or return comes off on its own date; a month is 30 days; rounded once at the end.
- The fee is the exact product rounded half away from zero: `erp_multiply_units(kurus_days, rate at three places, 3000000)`; whole units in a yen shop (`erp-whole-unit-amounts-worked-out.md`). A float `round()` gave 42.43 for 1035.00 owed 30 days at 4.1% on PHP 8.4+ (42.44 now, every version; bug hunt price rounding).
- What is owed is measured in the invoice's own currency (`grand_total`, settlements' `amount`, returns' `grand_total`, as `erp_invoice_open_amount()` does); `erp_late_fee_for_document()` turns fee and average into the base currency at the invoice's booked rate (`grand_total_base / grand_total`).
- Before (PR #13162) base figures were used: a USD invoice paid in full at a lower rate stayed "owing" the gap and earned a fee every day after it was paid; one part-paid at a higher rate stopped earning while dollars were still owed.
- The as-of date is capped at today in `erp_late_fee_account()`: a hand-made post with a later date charged days not yet come.
- `erp_late_fee_account()` collects the account's issued sales invoices due before the as-of date with their reductions: settlements (`erp_settlements`) and returns. A new source that lowers what is owed must be added to those reductions. A closed remainder counts as gone before the due date (`erp-close-remainder.md`). Money on the account no document has taken lowers it from the day it came in (`erp-held-money-named.md`).

## How is it written?
- Only as a one-line sales invoice draft by `erp_late_fee_draft()`, dated today, in the base currency, with each invoice's days and fee in the notes. The fee panel (`erp_late_fee_panel()`) on the account screen (`edit_erp_account.php`) and the reconciliation screen (`erp_reconciliation.php`) posts to `add_erp_late_fee_invoice.php`. Nothing reaches the ledger until the draft is issued; deleting it charges nothing.
- With a fee draft of the account already waiting, no second one is written: that draft is returned. The look and the write run under the account's `erp_start_lock('late_fee', …)`: a button pressed twice wrote two drafts, and issuing both charged the same days twice.
- `erp_late_fee_draft()` answers `'created' => false` when it found a waiting draft instead of writing one; the panel (`add_erp_late_fee_invoice.php`) and the API log "late payment fee draft was written" only on `'created' => true`.
- An issued fee invoice carries `erp_invoices.late_fee_through` (the period's last day); the next fee starts the day after (`erp_late_fee_charged_through()`), so no day is charged twice. A fee invoice itself earns no fee.

## What does the API do? (`includes/erp/api_reports.php`)
- `GET /erp/accounts/{id}/late-fee` and `POST /erp/accounts/{id}/late-fee-invoice` call the same functions. A waiting draft is answered with 200 instead of 201, also when two calls sent at once both passed the handler's look and the second found the first one's draft under the lock (before PR fixing #14809 that one answered 201 and logged a second write); `as_of` cannot be after today; 422 while fees are off or nothing is owed.
