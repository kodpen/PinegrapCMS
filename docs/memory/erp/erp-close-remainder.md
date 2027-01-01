---
name: erp-close-remainder
description: Close the remainder: a few cents left on an ERP invoice given up, up to a limit of the shop's own; what it writes, foreign invoices, returns, the period lock, rights, the API (#19118)
---

## How is a small remainder on an account closed?
- "Close the remainder" under Outstanding on the invoice (`edit_erp_invoice.php`, `erp_remainder_close()` in `includes/erp/remainder.php`), for an issued invoice whose open amount is above 0 and at or under `erp_remainder_limit` of `config_text` (minor units of the base currency). No row, the default, shows no button. By itself only one is closed: [[remainder-edoc-lowered]].
- Before (#19118) 0.03 stayed in the balance, the aging report, the overdue list and the reminder e-mail for good.
- Owner (2026-12-24, polls 428 and 431): a button with a limit the shop sets, not silence of the reminders alone.
- The limit is no `config` column: `config-table-no-varchar.md`.

## What does it write?
- One ledger row dated today, `kind = 'writeoff'`, `doc_type = 'remainder'`, `doc_id` = the invoice, allocated to it in `erp_settlements`. A sales invoice is credited, a purchase invoice debited. No till moves.
- The invoice then reads `paid`, so the balance, aging, overdue list and reminders drop it. The late payment fee counts it as gone from the start (`erp_remainder_late_fee_sql()`).
- Profit and loss: `given_up`, all credits less debits of kind `writeoff` with `doc_type` `remainder` or `cancel` by date (a rounded cash payment is `cash_rounding`, a line of its own: `counter-sale-cash-rounding.md`), so what a supplier lets go is income. It is the whole amount with tax: nothing is credited, so the tax stays owed. No country's bad debt relief is assumed.
- The accountant's pack gets a sheet "Small remainders given up" when the period has one (`erp_remainder_sheet()`).
- The invoice, its lines and its tax do not change. The audit trail gets a line from `remainder.php` itself, so callers do not log again.

## What about an invoice in another currency?
- The limit is compared at the invoice's booked rate (`erp_remainder_worth()`).
- The base value is what the booked total has left once every allocation is taken off at the invoice's rate (`erp_remainder_base()`). Converted on its own it could be a hundredth off, and closing would post that as an exchange difference. What the receipts' own rates did is still posted.

## How is it taken back?
- "Take the closed remainder back" in the Settlement table: `erp_settlement_remove()` hands a `remainder` allocation to `erp_remainder_take_back()`, which writes the opposite entry (`doc_type = 'cancel'`, `reverses`) and opens the invoice. Removing the allocation alone would leave the credit on the account.
- A closed period refuses both: closing by today's date, taking back by the date it was closed.
- A return takes it back on its own when the money covers what is left (`erp_remainder_after_return()`): the account would else owe the customer cents never paid.
- An invoice with a remainder a person closed is not cancelled until it is taken back.

## Who may, and what about two presses?
- The ERP cash right, not the read-only accountant (`erp_can_record_receipt()`).
- Checked again under the invoice's and the account's lock; the press carries the amount the question named, and another amount is refused.

## Is an overpaid invoice closed too?
- No. An invoice is never overpaid: the excess stays on the account and is the customer's money.

## How is the limit typed?
- Site Settings › Accounting › Small remainders, or ERP Settings for role 3: `erp_remainder_limit_read()` / `_text()`, no decimals for JPY, three for KWD (the third must be 0, amounts are kept in hundredths).

## What does the API do?
- `POST /erp/invoices/{id}/close-remainder` and `/reopen-remainder`, scope `erp_cash:write`.

Tests: `tests/erp_remainder_test.php`.

Related: docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-profit-report.md
