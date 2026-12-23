---
name: erp-store-credit-receipt-tie
description: Store credit given for a cancelled order whose receipt names no order: the warning after the refund, and the receipts offered on the order card's "Refund of the money" step (#18594)
---

## What happens when store credit is given and no receipt names the order? (#18594)
- The card is written, and the ERP posts nothing on a guess (erp-cancelled-order-store-credit.md): the account stays in credit by that payment. Before, nothing said so and no screen settled it.
- View Order now warns after "Give it as store credit" how much is still credit on the account and names the step that settles it (`erp_order_credit_message()`), to users who see the documents card.
- The step "Refund of the money" of "Invoice and delivery documents" offers the receipts that can be the order's, one button each, and asks first. The one picked is tied to the order (`erp_cash_transactions.order_id`) and `erp_store_credit_catch_up()` writes the entry, in one transaction (`erp_order_credit_tie()`).

## How much stays, and when is nothing said?
- `erp_order_credit_untied()` in `includes/erp/order_credit_tie.php`: the store credit given minus the part posted, at most the credit the account has once the order's standing invoice is off it. A payment never recorded left no credit: no warning, no step.
- Only a cancelled order with a known rate. While the invoice stands, the step still says "Recorded once the sale has been taken back."; the receipts come after the cancel or the return.

## Which receipts are offered?
- Receipts of the order's account that name no order, are not cancelled, close no invoice and are not of a bounced cheque; at most five, exact amounts first, then the newest.
- None above what was paid for the order and is not tied yet: all of a tied receipt counts as the order's money. A receipt that covers several orders is therefore not offered; the step says none fits and links to the account. Correct it by hand with the till recipe in erp-return-store-credit.md.

## Who can pick?
- The cash right, as for recording a refund. Others, and the read-only accountant, see the sentence without buttons. The action is `receipt_tie:<id>`; `erp_order_flow_run()` accepts it only while the step offers it, and the tie reads the list again under the locks.
