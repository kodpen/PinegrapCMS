---
name: subscriptions-service-unwell-hunt
description: Bug hunt of the renewals while the payment service is unwell (2026-12-31): a run cut off, a charge open at a cancel, a lost message, silence, half an answer; how a left note is settled
module: subscription_renewal_left, subscription_renewal, subscription_renewal_ask
---

## Which area was hunted?
- The store-run renewals (Stripe, iyzico) with no answer, a late, unknown or half answer, and a run killed at each step or started twice. A charge's note is the event `renewal_sent` (`subscriptions-renewal-not-sent.md`).

## What happens to a note no row waits for any more?
- `pg_subscription_renewals_left_run()`, before the held rows, from 35 minutes to 30 days after the charge. It asks the service:
- Killed after the row moved and before its order or `renewed` event: the money was taken, no order was written, nobody was told, and Number of Payments counted one too few. Now the order (unless one holds the payment), commission, event and mail are written.
- Killed after the row was held, before its event: such a row was never asked about and never ended. It gets `renewal_unclear` and is a held row.
- Cancelled while the charge was open: iyzico sends no message, so money taken was never heard of. Taken: the `renewals_waiting` alert names the payment, no order; not taken: the note goes.
- Refused: `renewal_failed` is written and mailed if the subscription still runs. No answer: the alert from the second day on. The next period's charge replaces the note, so the asking ends there.
- A row ended after 7 days without an answer is not asked again (`subscriptions-held-renewal.md`).

## What else was fixed?
- Stripe's paid message about a due row whose run was cut raised the alert "refund it if it is not owed"; it is now the renewal's payment.
- A payment confirmed on Stripe's page whose message never came ended the subscription after 7 days. Such rows are now asked about daily.
- A service that timed out was sent every due card, each held for an answer (up to 200 a run, 60 seconds each). It stops after three.
- iyzico's "success" without a payment number was taken as paid, with nothing to find or refund it by. Now unclear, asked about by its conversation id.
- A held renewal settled later whose order could not be written said nothing; the Site Log and the history now name the payment.
- Alerts of payments no renewal holds had no subject, so only the first one of a day was sent.

## What read clean?
- Two runs side by side (job lock, row lock, the row read again), the repeat under one reference, the unknown codes of both drivers, a refund or another amount in the answer, the staff's settling, "Update card" while a charge is open, Commerce switched off.
- A renewal is always one instalment.

## What was left?
- Stripe detaches the replaced card also when the new one's charge is still pending; the next renewal takes the newest card, so no wrong charge was found.
- A run killed inside the order's writing can leave an `incomplete` order beside the one written later.
- Not walked: the PayPal Payments Pro branch (`platform/recurring-payment-job-hunt.md`), the card pages of both services.

Tests: `tests/subscription_renewal_ask_test.php`; on a sandbox with stand-in answers, runs killed for real. No real service was asked.
Related: docs/memory/commerce/subscriptions-held-renewal.md, docs/memory/commerce/subscriptions-completion-paths.md
