---
name: counter-sale-order-screen
description: Order screen of a counter sale (type local): Walk-in customer, no Opt-In or IP row, the operator as "Sold by", Payment from the ERP receipts or "Paid at the counter"
module: order_view
---

## What does the Customer card show for a counter sale?
- Only for `orders.type = 'local'` (view_order.php, `$order_is_local`); other types keep their rows.
- No contact: the person and firm of the bill, when an ERP account without a contact was picked at the till, else "Walk-in customer" (person icon) in place of "No contact" (`pg_order_view_no_contact_text()`).
- No "Opt-In" row (nobody is asked at the till) and no "IP Address" row (it is the till's).
- No "User" row: `orders.user_id` of a counter sale is the operator (`pg_local_order_complete()`), named on Order Information as "Sold by".

## What does its Payment card show?
- What the sale recorded, from `pg_order_view_counter_payment()` (includes/fn/order_view.php, pure, `tests/order_cancel_effects_test.php`).
- ERP off (or not set up): "Paid at the counter"; nothing records the method.
- ERP on: the receipts settled against `orders.erp_invoice_id` (erp_settlements → erp_account_transactions `collection` → erp_cash_transactions, a receipt with a `cancel` reversal left out), one row each: method · till, amount; the amount links to `erp_receipt.php` for whoever holds the ERP cash right.
- ERP on, paid and not recorded yet (`orders.paid_at`): "Paid at the counter", pill "Payment to record" (`erp/erp-counter-paid-at.md`).
- ERP on and no receipt (Collect later, a failed invoice): "No payment recorded", and the head's pill says "Unpaid"; receipts short of the total: "Partially paid".
- Goods on a return invoice are not owed (#23104): a sale that took money is compared with the total less `pg_order_erp_returned()` (`returned`; list `pg_counter_sale_returned()`, search `pg_order_erp_returned_amount_sql()`). Before, one garment left out after the deposit and the rest paid still read "Partially paid" everywhere. A sale that took nothing keeps "Unpaid", even with everything returned.
- The orders list's Payment pill and its search words say the same (`pg_counter_sale_payment_pill()`, `pg_counter_sale_received_sql()` in `includes/fn/counter_sale.php`, #20246); before, the list called every counter sale "Paid". The "Awaiting payment" quick filter still leaves counter sales out.
- A sale that stands and whose invoice was cancelled in the ERP: card, pill, list and search read the receipts tied to the order; before, all said "Unpaid" with all its money in.

- The printed order says the same: `print-order-header-facts.md`.

## What does a cancelled counter sale say?
- One that still owes money: "Paid at the counter: give the money back by hand."; with the ERP on it adds "Receipt #N stays in the ERP." (the cancel does not reverse it).
- Once the refund is recorded the note is gone; after a part of it the note names what is left (#23286): `back` and `back_text`, from the figure of the Refund Pending banner less what a till paid back (`pg_credit_refund_cancel_owed()`). Before, it asked for the money again beside "Refunded".
- After "Cancel the invoice" the card and the printed order, of a sale that stands too, read the receipts tied to the order (`pg_order_view_counter_tied_sql()`). Before, the card said "No payment recorded" beside the Refund Pending banner (#20800).
- A sale with no receipt, or a total of 0, says nothing about money.
- The Payment word (head pill, the orders list and its search word), with the ERP on and `paid_at` 0: nothing came "No payment received", a part came no payment pill, all came "Paid"; a recorded refund says "Refunded". ERP off, or paid at the till: "Paid". Before, every cancelled counter sale said "Paid" (#20764).
- Its cancel box's "Put the stock back" switch is on (no parcel) and adds "The goods are expected back at the counter." (`order-cancel-stock.md`).

Related: commerce/order-cancel-box-effects.md, erp/erp-counter-sale-completion.md, commerce/counter-sale-cart-session.md
