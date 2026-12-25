---
name: payment-iyzico-lost-answers
description: iyzico's lost answer (timeout, dropped connection, gateway page): the payment is read back by conversation id, the Pay With Iyzico wait kept, a failed cancel told as failed
module: payments
---

## What happens when iyzico does not answer a card payment?
- `pg_payment_iyzico_sure_payment()` (`includes/payments/iyzico.php`), for the direct payment and the 3-D Secure return: an answer without a status, a `curl_<n>` body of a request that may have gone out, or a body the SDK's mapper fails on (`TypeError`) is lost. iyzico's payment detail is then read once; nothing is charged again.
- `paymentStatus` SUCCESS and the payment is this one: the order completes as usual. FAILURE: an ordinary refusal, the shopper may try again.
- Anything else (no answer again, not found, INIT_THREEDS, CALLBACK_THREEDS, another payment): `unclear`, "No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.", and a Site Log line with the order, the payment id, the conversation id and what to look for.
- A request that never left the server (`pg_payment_iyzico_curl_unsent_codes()`) stays a plain refusal.
- The next try asks about it first (`payment-iyzico-earlier-payment.md`).

## When is a payment read back taken for this one?
- It is asked for by our own conversation id only. Direct payment: the paid price and the basket id must match too, as the id is nine random digits and the basket id is only the page's.
- 3-D Secure return: iyzico's payment id must be the posted one, and the price the started one. The posted id is the browser's, so it is never looked up alone: a paid payment of another order would answer to it.
- A payment that does not match is never cancelled, as it may belong to another order.

## What becomes of a 3-D Secure return nobody answered?
- Its row is given back and the wait kept: the same return sent again reads the payment first and finishes the order (`payment-provider-of-order.md`). A request that never left the server, and keys iyzico refuses (1000, 1001), count as not answered here.

## What if the Pay With Iyzico result cannot be read?
- `pg_payment_pay_with_iyzico_read()` reads it twice (reading takes no money). Then `unclear` with the session state kept, so the same return sent again can still finish the order.

## What does a failed cancel say?
- `pg_payment_iyzico_void()` answers `cancelled` and `log`. Refused or not answered: "… could not be undone automatically. The store will refund it.", and MANUAL REFUND REQUIRED in the Site Log. Only iyzico's success reads "The payment was cancelled."

## What is proven of the lookup by conversation id?
- iyzico's page "Retrieve Payment" (`/payment/detail`) says of `paymentConversationId`: "Required if paymentId is not sent"; the same schema lists `paymentId` as required. The shipped SDK sends either, its sample both.
- Not tried on a sandbox. If iyzico refuses the lookup, the shopper gets the "do not pay again" answer, never a second charge.

## Tests?
- `tests/payment_unanswered_test.php`.

Related: commerce/payment-lost-answers.md, commerce/payment-driver-iyzico.md, commerce/payment-iyzico-threeds-return.md, commerce/payment-pay-with-iyzico-return.md
