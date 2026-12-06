---
name: erp-receipt-rate-and-invoice-lock
description: A receipt locks the invoice it closes; a panel transfer between foreign-currency tills without a recorded rate is refused, not written one to one; receipt and transfer rates are bounded
---

## Can two receipts at once close the same invoice twice?
- No. Inside its transaction `erp_post_receipt()` reads the named invoice again with `FOR UPDATE` before it works out the open amount. Before, two receipts at the same moment (two tabs, the invoice screen and a bank statement line, an API retry) both read the same open amount and each allocated all of it, so `paid_total` came out twice the total.
- The second receipt now waits for the first commit; the invoice is then closed, so it is refused with "That invoice is already closed." and writes nothing.
- Lock order: a payment locks its till first (`erp_till_outflow_refusal()`), then the invoice; `erp_settlement_allocate()` locks the ledger row, then the invoice. A new receipt's ledger row is fresh, so the two never wait on each other in a circle.

## What rate does a panel transfer use between two foreign-currency tills?
- `erp_transfer_rate_pick($known, $sent)` (pure): the day's recorded rate, the one sent (the API's `exchange_rate`) only when none is recorded, else 0.
- At 0 `erp_post_transfer()` refuses: "No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates, then record the transfer." The Transfer screen has no rate box. Before, it fell back to a rate of 1, so 1,000 USD moved counted as 1,000 in the store's currency in `amount_base`. The API refused this case already.

## How large may a receipt's rate be?
- `erp_receipt_rate_refusal($amount, $rate)` is asked by `erp_post_receipt_check()` (screen, API, dry run, bank statement line, counter sale): `erp_exchange_rate_refusal()` (a rate the column cannot store: "The exchange rate is too large.") and `erp_base_amount_fits()` ("The amount is too large in the home currency."), the bounds a manual invoice already keeps.
- Add Receipt asks it before it posts and shows the reason on the box to fix: `erp_receipt_rate_refusal_field($amount, $rate)` (pure) gives `exchange_rate` (Exchange Rate box) or `amount` (Amount box). Before (#13188), a rate like `1.000.000.000.000` came back as a generic error at the top of the form.
- A payment is the same function with `direction` `payment`; cheques and the counter sale post through it too.

## Is a transfer's rate bounded?
- Yes, since #13188. `erp_post_transfer()` asks `erp_receipt_rate_refusal()` before its transaction, and the API's `POST` transfer asks it before the dry run, naming `exchange_rate` or `amount`. Only the API can send a rate (when none is recorded for the day); before, a huge one was written to the rate column and multiplied past the integer range.

Test: `tests/erp_receipt_till_hunt_test.php`.

Related: docs/memory/erp/erp-receipt-corrections-and-gift-card.md, docs/memory/erp/erp-invoice-settlement.md
