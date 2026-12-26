---
name: erp-fx-square-account
description: An ERP account kept in a foreign currency and at zero in it has no home currency balance: when the difference is written, on which date, what takes it back, the press for an old one
---

## What happens when a foreign account comes to zero in its own currency?
- What is left of its home currency balance is written as an exchange difference, in the transaction of the move that brought it there, on that move's date. Decision: `workflow/decisions-made-product-317.md` (#18858).
- Before, only a closing invoice posted one (`erp-money-and-currency.md`). A supplier's refund of a return at another rate closes no document: the account read 0.00 EUR and "you owe" 0.20 USD, on the Accounts list and in the reconciliation letter too.
- `erp_tx_commit()` calls `erp_fx_square_settle()` (`includes/erp/fx.php`) before the outermost commit, so every path is covered: receipts, returns, cancels, invoices after an advance, cheques. A refusal rolls the whole posting back.
- Row: `kind='fx_diff'`, `doc_type='fx_square'`, `doc_id` = the last ledger row in the account's currency. Not while `erp_fx_auto_diff()` is off.

## Which figures count?
- With a deposit held, two sums, each at zero by itself: `erp-fx-two-positions.md`.
- `erp_fx_square_position()`: the movements in the account's currency and the differences written for them. A home currency invoice still open on a euro account is real money and stays owed.
- An account kept in the home currency follows the same rule for each foreign currency on it: `erp-fx-square-home-account.md`.

## Is a closed invoice's difference counted twice?
- No. `erp_fx_post_difference()` posts nothing for an invoice whose money, returns and own row were all on the account when a standing `fx_square` was written (`erp_fx_square_covers()`): an unallocated receipt allocated later moves nothing.
- The cover ends when an earlier difference it was worked out with is reversed.
- An allocation removed from a square account: the invoice's difference is reversed on its own day and the same amount written again as `fx_square`, on the day of the account's last movement (`erp-fx-difference-date.md`).

## What takes it back?
- A cancel of any movement of that run to zero (receipt, return, invoice, a bounced cheque): `erp_fx_square_withdraw()`. A paid invoice whose gap was inside it then gets its own difference.
- A run is what stands between two zeros: cancelling a receipt of an earlier run leaves a later difference.
- A `cancel` ledger row whose `doc_id` is not an invoice or a return names its row in `reverses` (`erp_account_post()`).

## What about an account that already stood at zero with a balance left?
- Nothing is corrected by itself, but for a difference that counted a held deposit as paid (`erp-fx-two-positions.md`). Edit Account says so in the Balance card and "Write the exchange difference" writes it (`erp_fx_square_post()`), on the day of its last movement in that currency.
- An allocation on such an account leaves the old balance as it is; the next time a movement brings the account to zero, all of it is written.
- In a locked period it is written on the first open day, and the line says so (`erp-fx-difference-date.md`).

## Which trap does the Balance card hold?
- It stands inside the account form, and a form inside a form is dropped. Its buttons name a form printed after it (`form="erp_fx_square_form"`, `form="erp_late_fee_form"`). Before, "Late payment fee invoice" there saved the account and went to the Accounts list.

Tests: `tests/erp_fx_square_account_test.php`. Related: docs/memory/erp/erp-receipt-corrections-and-gift-card.md, docs/memory/erp/erp-account-fc-position-side.md, docs/memory/erp/erp-lock-order.md
