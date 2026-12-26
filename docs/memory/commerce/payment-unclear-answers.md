---
name: payment-unclear-answers
description: The 'unclear' flag of a payment driver's answer, how the iyzico refund sets it, what a return's refund does with it and who honours it (#970, PR #1260)
---

## What is an unclear answer?
- `pg_payment_answer()` carries `unclear` (bool): a failure that does not say whether the service did the operation. False on every success and on a plain refusal.
- Set by the driver (`'unclear' => true`, or `pg_payment_unclear($error, $raw)`), by `pg_payment_answer()` when a success has a status the operation cannot have, and by `pg_payment_call()` when the driver throws an exception (message "The payment service could not be reached.", `raw.exception`). A thrown PHP `\Error` (no curl extension, a bug in the driver) is a plain refusal: nothing was sent.

## How does the iyzico refund tell them apart?
- `pg_payment_iyzico_refund_answer()` (pure): `success` → refunded; `curl_<n>` with n in `pg_payment_iyzico_curl_unsent_codes()` (DNS, connect, TLS handshake, certificate or CA bundle: the request never left) → a plain refusal with cURL's words, so the return can be refunded again once the server is fixed; any other `curl_<n>` (28 timeout, 52 empty reply, 55/56 send/receive) or a body without a status → unclear; a body that is not JSON (the SDK's mapper throws `TypeError`, e.g. a 502 page) → unclear "cannot be read", `raw.exception` = `TypeError`, its text in `raw.message`; any other status → a refusal with iyzico's words.
- 28 stays unclear although it can be a connect timeout: telling them apart means reading cURL's English text.
- Unclear errors end in "Check the payment on the service's own screen before trying again.", so the order screen shows that warning too.

## What does a return's refund do with it? (pg_return_refund())
- A driver refund never stores the form's typed reference; only the service's refund id.
- Refusal: the return goes back to `received`; `pg_return_refund_refused_line()` logs the return, order, amount, service and what came back.
- Unclear: the return stays `refunded` with `refund_unclear` = 1 and nothing is booked, until its attempt is settled (`order-refund-attempts.md`). Paid books it, with mail, tickets and points as at once. Not paid: `pg_return_refund_undone()` puts the return back to received or approved, also one closed meanwhile.
- Returns made before the attempts were booked at once, with the note `Return request #N (unconfirmed: …)`; the readers still know it.
- Screen and log: `pg_return_refund_service_words($answer)` gives the screen words (`raw.message` only when `raw.exception` is not set) and the log detail; an empty one reads "no answer". Never PHP's own error text or the driver's whole sentence on the screen.
- The ERP return invoice is issued by hand from the invoice after a refund settled later.

## Who honours unclear?
- Every refund and the cancellation's void: the attempt stays open (`order-refund-attempts.md`). The checkout: an alert (`payment-unclear-alert.md`).
- Stripe's refund is `unclear` unless made, `failed`, `canceled`, refused by Stripe's own error, or never sent.

## What was the symptom? (#970)
- A timeout or a 502 reopened the return to `received`; the next click sent a second AmountBaseRefund.

## Tests?
- `tests/payment_unclear_answer_test.php` (stand-in HTTP client returning raw bodies or throwing `\Error` / `RuntimeException`), the screen text never carrying `.php` or the driver's nested sentence.

Related: docs/memory/commerce/order-returns-refund.md, docs/memory/commerce/order-returns-refund-columns.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/payment-drivers.md
