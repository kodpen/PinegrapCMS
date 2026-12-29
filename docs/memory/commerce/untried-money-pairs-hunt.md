---
name: untried-money-pairs-hunt
description: Bug hunt of untried money pairs (2026-12-28): refund by lines with a set, a form fee, stock locations; a back-dated till; exchanges with invoices; a shop in yen; what was fixed and left
module: return_invoice_found
---

## Which pairs were hunted?
- Those the pull requests of 2026.11.0 said they had not tried: a refund by lines with a set, with a form fee paid by card, with stock locations; a till outflow of an earlier day; an exchange with its invoices; order, part refund, exchange, credit note and report in a shop whose base currency is yen.

## What was fixed? (PR #22773)
- A summed set's price was converted twice when the move of the base currency ended in the request that saved it: 51,740 yen became 7,830,864. The part prices summed keep whole yen. `base-currency-move-catalogue-job.md`.
- An exchange order in yen whose tax is one yen from its lines' got no invoice ("does not match the order total"): `erp_order_lines()` closes the gap in the currency's own unit.
- An equal exchange left a cent open for the buyer or the shop: `order-exchange-made.md`.
- A second return invoice for the same goods, while others of that line stayed with the buyer: offered by the Exchange card after the first was issued, and opened by the refund after the exchange order was cancelled. The customer's account showed that money owed twice. `pg_return_invoice_issued()`, `fn/return_invoice_found.php`.
- The refund after a cancelled exchange came out one hundredth above its return invoice, and View Order then offered a second one with the goods the customer kept (#23161): `erp/erp-order-refund-covered-by-pieces.md`.
- The tax report wrote 124,070.00 JPY: `pg_oss_money_text()` takes the currency (`whole-unit-currency-printing.md`).

## What read clean on the sandbox?
- Refunds by lines of sets at random (euro, yen, dollar, gift card, coupon, two locations), mixed with returns and cancels: card service, till, account, return invoices and stock agree.
- A form fee of three products, with and without a contact; the record reads "Payment Refunded".
- Units go back to the location the order took them from, also one switched off since.
- A transfer above the till's balance on that day, or dated ahead, is refused; a card refund goes through with a short till, and View Order asks for its payment.
- In yen: random orders, refunds, returns, exchanges, a refund by the API, a counter sale; 148 panel screens and 632 mails show no other decimals; the VAT report's lines add up to its documents.
- An exchange, its cancel and the refund that follows, in dollars, euro and yen: money and documents agree.

## What was left?
- A return whose pieces a refund by lines gave back too counts as invoiced when that refund's return invoice has the same pieces.
- A till kept in the old currency takes no money of the new one after the move; the sale names it.
- Read only by the unit tests: a deposit in a foreign currency (`erp_held_deposit_test.php`).
- Not tried: the bank's side of a payout, MySQL 5.7 and 8.

Related: docs/memory/commerce/order-exchange-hunt.md, docs/memory/commerce/base-currency-move-parts.md
