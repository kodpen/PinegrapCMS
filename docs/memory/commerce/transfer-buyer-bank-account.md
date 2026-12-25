---
name: transfer-buyer-bank-account
description: The shop's bank and IBAN or account number a transfer buyer reads (payment step, order page, order e-mail): which ERP account is taken, when the method reads "Bank transfer", when nothing changes
module: transfer_buyer_account
---

## Which bank account does a buyer who pays by transfer read?
- Owner (2026-12-23, poll 407): with the ERP on, the buyer is told where to pay. No setting and no schema step: the account is the first active one of kind Bank, in the order of the Cash and Bank screen, that carries an IBAN in the order's currency (`pg_transfer_account_pick()`, pure; `pg_transfer_account()`).
- Where no such account has an IBAN, the first with an account number is taken ([[bank-account-without-iban]]). The IBAN goes first, so no shop's buyers read another account than before.
- A blank stored currency is the store's. An account in another currency is never offered, and an entry without a digit is passed over.
- Only the bank's name, the number, the bank's local code and the SWIFT code go out: never the account's own name, which is the shop's internal one, nor its balance. The record has no account holder, so none is said.

## What does the buyer read, and where?
- Bank, IBAN in groups of four (the Copy button copies it without spaces) or the account number as written (copied as written), the bank's code and the SWIFT code where filled in, the order number as "Payment reference", "Amount to pay" in the order's own currency, and "Please pay within N day(s) of your order." while the setting that cancels unpaid transfer orders is on and those days are not over.
- Payment step (Order Preview, and classic Express Order since #20607): the box shows while the method is chosen. There is no order number yet, so it says the order number will be the reference, and no amount. Where the form disables the method (the designed checkout at a total of 0) the box goes.
- Order page (My Account's and the receipt page, classic and designed) and order e-mail (HTML and plain text): above the order. The page draws it and not the layout, so a custom layout saved earlier has it.

## What on a page read from right to left?
- The account number and the codes carry `dir="ltr"`, and in the plain-text e-mail a mark (U+200E) before them: groups of digits alone would be shown in the wrong order.

## When is the method called "Bank transfer"?
- While such an account exists for the order. It takes the place of the standard "Offline Payment" only: an Offline Payment Label the shop wrote on its page stays (`pg_transfer_checkout_label()`, `pg_transfer_order_name()`).

## When does nothing change?
- Without the ERP or a fitting account; cash on delivery (`pg_cod_event_on()`); an order on the customer's account; a booking's deposit, which is paid on arrival.
- The box is gone, the name stays, once the order is paid, refunded in any part or cancelled: `pg_transfer_order_awaits()` is the one place that decides it. An order paid in part names the money still open.

## Why does the box's script listen for a captured click?
- The classic sample site's theme checks the radio itself and clicks it with jQuery: no `change` comes, and jQuery stops the click before it reaches the form. A listener for `change` alone never showed the box there.
- In a custom layout the box comes with the system part at the end of the form; the script moves it under the method's radio, or above the last purchase button when the method is the only one.

## Which doors do not say it yet?
- The designed one-page checkout (`includes/fn/widgets_express_order.php`) and the classic Express Order page (`get_express_order.php`), whose files other work held: each needs `pg_transfer_checkout_label()` for the name and `pg_transfer_checkout_html()` for the box. Their orders' pages and e-mails say it.

Tests: `tests/transfer_buyer_account_test.php`.

Related: docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/erp/erp-order-part-payment.md, docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/payment-method-lists.md
