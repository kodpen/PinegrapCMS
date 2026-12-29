---
name: erp-cancelled-order-store-credit
description: A cancelled order's refund given as store credit on the ERP account, with a standing, cancelled or missing invoice, its rate difference, money no record ties to the order (#18501)
module: store_credit_refunds
---

## What does a cancelled order given back as store credit post? (#18501, PR #18573)
- Before: nothing, so the customer's account stayed in credit by the payment the card had already given back.
- Its invoice stands: the same entries as a return (`erp_store_credit_given()`, erp-return-store-credit.md); cancelling the invoice afterwards takes the sale off.
- No standing invoice (cancelled or never issued): `erp_store_credit_order_given()` (`includes/erp/settlement.php`) turns round the payment part alone, on each account that holds the order's receipts. The gift card part needs nothing: its credit left with the invoice or never came.
- One debit, `kind = adjustment`, `doc_type = store_credit_order`, `doc_id` the order, in the order's currency at its rate (`erp_order_invoice_currency()`); money that came in another one counts at its own day's rate (erp-store-credit-other-currency.md). The statement says "Order #… - Store credit".
- At most the order's receipts, less its payments back, less what is posted already (`erp_store_credit_order_due()`). A receipt never recorded posts nothing.

## And when the receipt came in at another rate?
- Once all of the order's money is turned round, the gap is a `kind = fx_diff` row of the same `doc_type`, "Exchange difference on Order #…", with the automatic exchange difference setting on. It is also written when the invoice is cancelled after the refund.

## When is it written?
- With the refund (`pg_credit_refund_cancelled_order_locked()`): entries, card and `order_refunds` rows in one transaction, under the order's invoicing lock. Refused books (period lock) put the refund status back and write no card.
- With a receipt recorded later that names the order, and with the cancel of its invoice: `erp_store_credit_catch_up()`, which `erp_invoice_cancel()` calls too. An order that is not cancelled and has no standing invoice waits for its next invoice.

## Which receipts count as the order's?
- Those with `erp_cash_transactions.order_id`, less what is allocated to other invoices. The order card's Cancel the invoice step ties a receipt spent wholly on that invoice.
- A receipt nothing ties to the order (recorded without naming it, or its allocation removed on the invoice screen) is left on the account: the architect settled that nothing is posted on a guess, as in erp-order-cancel-and-refund.md. The message after the refund says so, and the order card offers the receipts for a person to pick: erp-store-credit-receipt-tie.md.
- The order card's Refund step no longer guesses an amount owed from the account's credit once the order has a `credit` refund row: it offered the same money again in cash.

## Which refund types leave the account open?
- Posted by the refund itself: `return_credit` and `credit` (payment money as store credit), `return_gift_card` (the gift card part).
- Not posted, the money out is a payment recorded from the order's card (its Refund step asks for it): `refund` (paid back on the order screen), `return` (paid back by the gateway for a return), `return_manual` (paid back by hand). `points` is no money.

Tests: `tests/erp_store_credit_cancelled_order_test.php`. Related: erp-lock-order.md, erp-order-cancel-and-refund.md, `commerce/store-credit-refunds.md`, docs/memory/commerce/refund-credit-after-till.md
