---
name: erp-start-mid-year-hunt
description: "Starting the ERP in the middle of the year: opening balances of accounts opened from contacts, opening rate and stock cost, the aging note, orders older than the opening"
module: erp_openings
---

## How does a firm that is already trading put its opening balances in?
- Accounts, "Opening balances" (`erp_accounts.php?view=openings`, `includes/fn/erp_openings.php`): one date and the active accounts that have no opening entry yet, each with an amount. Accounts opened from contacts, by the CSV import or by an order's first invoice are all there. Before, only Add Account had an opening card, so a store that opened its accounts from its orders could never enter what they owed.
- What each row does is worked out by `erp_openings_read()` before anything is written; one wrong row holds the whole form, and the rows are booked in one transaction, so half a list is never booked. The accounts are locked first (`erp_openings_book()`). An account with an opening entry is not listed. The form starts on the date of the last opening booked, moved past the period lock.
- A foreign-currency account takes the recorded rate of the date, or the rate typed on its row. Add Account takes the recorded rate only; without one its refusal names the Opening balances screen. It said "enter the rate" and had no box, and a store that has just switched foreign currency on has no rate for last month.
- Under 576 px the row's boxes (who owes, amount, rate) stand under one another, each as wide as the card: side by side the select had 80 px for "schuldet Ihnen" (110 px) and cut it, and a wider select would cut the amount.

## Is a cheque in hand or an open order part of an opening balance?
- A cheque taken before the start: the opening keeps the debt it pays, then the cheque is entered on Cheques and takes it off. An opening that is already less the cheque counts it twice.
- An order without an invoice here: either it is in the opening or it is invoiced here, never both. Invoice an Order marks an order dated on or before its customer's opening, and the created invoice says it again (`erp_opening_covers_order()`). The orders of the years before are kept out of that list by the day the books start (`erp-books-start-date.md`).

## How does stock on hand get a cost before the first purchase?
- Stock and cost, "Opening costs" (`erp_stock.php?view=costs`): the products that track stock and have no purchase and no make yet (`erp-make-ledger.md`), each with a unit cost, kept in `erp_product_costs.avg_cost` with `last_move_id` 0. No stock move and no count change. The first purchase is then averaged with the stock on hand; without it the first purchase's cost is taken for all of it.
- Sales already invoiced need nothing more: the profit report costs a line without a cost at today's average (`erp-profit-report-rows.md`).

## What does the aging report say on the first day?
- It ages invoices, and an opening balance is no invoice. A note under the report names how many accounts have an opening balance of that side by that date, how much in all, and links to Accounts (`erp_openings_aging_note()`); before, a report with nothing in it read as if nobody owed anything.
