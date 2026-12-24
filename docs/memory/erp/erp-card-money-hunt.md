---
name: erp-card-money-hunt
description: Bug hunt of a month's card money (2026-12-24): a provider's till, payouts after commission, refunds, a payment taken back, two currencies, the bank statement; what was fixed, read clean, left
---

## How does a month of card payments reach the bank in the ERP?
- Each provider is a till of type Card terminal, kept in the currency it pays in. An order's receipt goes into that till and closes the order's invoice; no payment records it by itself (#19218).
- A payout is two entries out of that till: a Transfer to the bank account of what arrived, and an Expense paid from the till for the commission. What is left in the till is what the provider still owes the shop.
- A refund is a payment out of the till, from the order card's "Refund of the money" step.
- A payment the buyer's bank took back: cancel the receipt. The till falls today, the invoice asks for its money again and Receivables shows it. A receipt inside the period lock cannot be cancelled: record a payment to the buyer instead; the invoice then stays paid and only the account owes.
- Payout files are not imported and no payout is split over orders: [[erp-not-built-on-purpose]].

## What was fixed?
- A line whose movement was recorded after the statement was taken in stayed "To do", with Record and Set aside only: a payout's transfer, written with the statement in hand, or a receipt. A suggestion could even record the money a second time. Now the line says "The books already have a movement of this amount." with Match it, the toolbar has "Match N line(s) to the books" (`erp_bank_statement_match_again()`), and such a line gets no suggestion.
- Matching writes nothing in the books, so a line inside the period lock can be matched too.
- "Not this movement" puts the line back to "To do", where the same movement is offered again; Record… stays beside it.
- Sales of one price that the provider books days later: each line took the nearest free movement in turn, so of 100 sales booked one to three days later 4 to 10 lines were left without one, though the books had them all, and most others stood on another buyer's receipt. `erp_bank_pair_lines()` pairs the statement as a whole, and all 100 stood on their own.

Tests: `tests/erp_card_money_hunt_test.php`.

## What read clean?
- 200 orders, two providers, four weekly payouts each: every invoice paid, every buyer at 0, each till left with the days after its last payout.
- The month's figures: the tills' closings add up to the cash flow report's closing, the commission is an expense of its month, and net profit differs from the cash only by the exchange differences of the two EUR orders.
- A refund after the payout, in full, and a receipt cancelled: till, account, invoice and dashboard agree.
- The accountant pack's till and balance sheets take the same figures as of the period's end (read in the code).

## What was left?
- #19397: the refund step of an order in another currency works in the home currency, so it asks for the exchange gain too (`order_flow.php` was held).
- #19398 (decision): a payout in the store's currency cannot leave a till kept in another one.
- #19399 (decision): a refund at another rate leaves a balance on a buyer's home currency account.
- A bank line cannot be recorded as a transfer from another till; the transfer is entered on its own screen and the line matched to it.

Related: docs/memory/erp/erp-bank-statement-matching.md, docs/memory/erp/erp-order-cancel-and-refund.md
