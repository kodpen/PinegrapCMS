---
name: gift-card-rest-paid-record
description: What a customer paid afterwards for the part the gift cards left short is kept as an order_refunds record row of type gift_card_rest_paid and owed back once by a cancellation and a return (#24342)
module: ecommerce, order_cancel_parts, credit_in_totals, order_part_payment
---

## Where is the money a customer paid for the gift cards' shortfall kept?
- In an `order_refunds` row of `refund_type` `gift_card_rest_paid`, `amount_cents` 0, `notes` `Gift card rest paid: N` (never translated; N in minor units of the order's currency). `pg_order_gift_card_short_paid()` writes it, only when its UPDATE changed the order, so a second press writes none.
- Architect (2027-01-01): a record row as the reward points' (`order-cancel-points.md`); no column or table, and not moved into `orders.total`, which would then be more than the payment service took. Nothing is filled in for older orders.
- Symptom fixed (#24342, PR #24351): $216.53 paid for a card that fell short was owed back by no cancel and no return.
- Not for the rest of an exchange: that one is inside `orders.total` (`pg_order_money_asked()`).

## Who counts it?
- `pg_order_gift_card_rest_sql()` / `pg_order_gift_card_rest()` read it. `pg_order_gift_card_came_sql()` is what the cards gave plus it: use this beside `pg_order_gift_card_owed*()`, which add it too. `pg_order_gift_card_redeemed_sql()` stays the cards alone (ERP settlement, Xero, a card's own line).
- So the cancel, its credit, a return's store credit or recorded refund, the refund state, Restore Order and a booking deposit count it. `pg_form_payment_stands_sql()` writes the sum out by hand.
- Through the payment service a refund stops at the payment money, as for a gift card's part.

## How is it named apart?
- `pg_order_cancel_parts()` gives `rest`: what went back came off it first, then off the cards. The cancel box, the notices, the site log (a REFUND ACTION REQUIRED line of its own) and the cancellation e-mail name it.
- View Order and Print Order: `pg_credit_order_totals_lines_staff()` gives the cards what they gave and adds "Paid afterwards (not covered by gift cards)". The customer's receipt, My Account and the printed invoice still show the whole amount as the gift card's.

## Is it owed twice after an undo or a restore?
- No. Undo of a payment takes back `paid_at` alone: the row stays and only its amount and the cards' stay owed. Restore Order leaves the row; what was given back stands as `return_gift_card` rows.
- With the ERP on and the payment not marked, a receipt may be of this money: `pg_order_cancel_came_sql()` and `pg_return_received()` take the receipts for it first, else it would be owed twice.

## Which readers of order_refunds leave it out?
- `pg_order_has_return()` and the accounting sync's changed refunds by type, as `points`; the others sum `amount_cents` (0) or ask for a type or `amount_cents > 0`. New code that counts the rows must leave both types out.
- Erasing a person empties `order_refunds.notes`, but not of this row: its amount would be lost, and it names nobody.

## What is not covered?
- The ERP writes no account entry for this part when it is given as store credit; it turns round only what the cards' entry holds.

Test: `tests/gift_card_rest_paid_test.php`. Related: `gift-card-short-awaiting-payment.md`, `order-gift-card-owed.md`.
