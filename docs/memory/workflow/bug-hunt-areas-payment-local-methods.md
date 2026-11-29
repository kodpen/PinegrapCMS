---
name: bug-hunt-areas-payment-local-methods
description: Bug hunt of the Stripe local payment methods (LP1 to LP3, 2026-11-29, PR #12364): two refusal sentences fixed, one issue opened, what was read clean
---

## What was the area?
- Area 2 of `bug-hunt-areas-9.md`: `includes/payments/stripe.php` (method list, later result, BLIK), `includes/payments/driver.php`, `includes/fn/payments.php`, `get_order_receipt_in_plain_text.php`.

## What did it fix? (PR #12364)
- A visitor back from iDEAL, Bancontact, Klarna... without finishing (or refused there) read "Your card could not be verified. Please try again or use another card.": `pg_payment_stripe_intent_answer()` gave a listed method the card sentences. It now says "The payment with iDEAL was not completed. Please try again or choose another payment method." (`commerce/payment-stripe-local-methods.md`).
- A BLIK code Stripe refused at once (402 on the confirm call) read "Your card was declined." or "Your card has insufficient funds.": the driver's API version answers `generic_decline`, and only `code_invalid` / `code_expired` were read as BLIK's. Every 402 of the BLIK call now reads BLIK's sentences (`commerce/payment-stripe-blik-deferred.md`).

## What became an issue?
- #12361: an order a Stripe message completes (the visitor closed BLIK's waiting page or never came back from the bank) keeps no method name: `card_type` stays empty, so the mail shows empty Card Type and Card Number. The fix lies in `callback.php` and the completion in `includes/fn/ecommerce.php`.

## What was read clean?
- The method list and its switches, the types sent (currency, Authorize, repeating order), page and intent agreeing, BLIK offered only with `page_step`, the code taken out of the request, idempotency keys, the waiting page and its script, the return's amount check and void, the later result (`processing` → pending, webhook succeeded/failed), refund and cancel of an intent, the answer shape in `driver.php`, "Paid with" in the plain-text mail.

## What was left without an issue?
- A SEPA order marked paid by the webhook records no Stripe fee (the fee comes only with a `succeeded` answer that expands the balance transaction). A gap, not a fault: no ERP decision says it must.

## How was it checked?
- New cases in `tests/payment_stripe_methods_test.php`, each red before its fix. No Stripe call (no test keys) and no browser run.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/payment-stripe-local-methods.md, docs/memory/commerce/payment-stripe-blik-deferred.md
