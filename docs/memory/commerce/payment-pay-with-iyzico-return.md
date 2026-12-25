---
name: payment-pay-with-iyzico-return
description: What the Pay With Iyzico return checks before the order is paid: token and order, iyzico's paymentStatus and fraudStatus, the amount; the unpaid order it once completed (iyzico bug hunt)
---

## What does the return check, in order?
- `pg_payment_pay_with_iyzico_complete_with()` (includes/payments/iyzico.php): the posted token must be the session state's, for the session's order, else "Session could not be verified" and iyzico is not asked.
- iyzico's checkout form detail (`PayWithIyzico::retrieve`): not readable twice → "do not pay again", the wait kept (`payment-iyzico-lost-answers.md`); a `status` other than success → "Payment could not be verified. Please try again.".
- `paymentStatus` other than `SUCCESS` (any case) → the same sentence, no cancel, the wait kept unless it is `FAILURE`, one Site Log line with payment id, order, payment status, code and message. An answer without the field is read as before.
- `fraudStatus` -1 → "Payment was found to be risky and rejected."; 0 is logged ("holds payment … for a fraud review") and paid, as on the card (`payment-iyzico-threeds-return.md`).
- Amount: the order still at the started total, iyzico's paid price equal to it (more only with two or more instalments), else the payment is cancelled (`pg_payment_iyzico_void()`).

## Why is paymentStatus read?
- `status` is the request's result. The payment's own is `paymentStatus` (SUCCESS, FAILURE, INIT_THREEDS, CALLBACK_THREEDS, …). A card refused on iyzico's page or a 3-D Secure the buyer never finished still answers success with a payment id and the price.
- Before (fixed in the iyzico bug hunt, #13650), such an answer completed the order as paid with no money taken; the token is in iyzico's page address, so a buyer could post it back after a refused card.

## What was not verified?
- No iyzico sandbox run: the values follow iyzico's checkout form documentation and the bundled SDK's `PayWithIyzico::getPaymentStatus()`.

## Tests
- `tests/payment_iyzico_test.php` (`*_pay_with_iyzico_return_needs_a_successful_payment`, `*_reads_the_fraud_status`).

Related: docs/memory/commerce/payment-driver-iyzico.md, docs/memory/commerce/payment-iyzico-checkout.md
