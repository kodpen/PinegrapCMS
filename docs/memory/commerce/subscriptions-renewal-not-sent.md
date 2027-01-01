---
name: subscriptions-renewal-not-sent
description: A renewal that never reached the payment service waits (no try, no customer mail); one sent without an answer is asked about before anything else; what Stripe and iyzico answer
module: subscription_renewal_ask, subscription_renewal_left, subscription_renewal, payments
---

## Which three answers does a driver give for a renewal that was not paid?
- `charge` in the answer of `charge_renewal()`: `refused` (the service refused the card), `unsent` (no card was asked), `unclear` (sent, nobody knows). None of them, or a driver that threw: `unclear`, never the customer's failure (`pg_payment_answer_charge()`). Architect (2026-12-24).

| | refused | unsent | unclear |
|---|---|---|---|
| Stripe | 402, card errors, payment method missing, no card left | nothing left the server, Customer missing, keys (401, 403), 429, a request it does not take | lost answer (asked once more under the same key), 5xx, the key used before |
| iyzico | codes 10000 to 10999, 12 to 15, 3006, 6001, card no longer in the wallet, fraud -1 | the wallet not read or not found (3005), cURL before sending, keys (1000 to 1009), request check (5xxx and the like) | lost answer, a page that is not JSON, 1, 2, 100001, an unknown code |

- Only these two drivers charge renewals.

## What happens to a renewal that was never sent?
- It waits as one whose keys are missing (`subscriptions-provider-keys.md`): tries, status and `next_charge_at` stay, no customer mail, no end. One `renewal_unsent` event a date.
- The alert `renewals_waiting` names the service from the second failed day on. Three rows in a row not reached, or sent without any answer (a timeout): that service is left alone for the run, the rest stay due.
- A first order that is gone waits too; the alert says to cancel what should not go on. Before: the retry ladder and "payment failed" to the customer.

## What happens to one that was sent?
- Before it goes out a `renewal_sent` event keeps its reference (`pg_subscription_renewal_reference()`: subscription, date, try, first order) and amount; it is deleted once the outcome is known. It cannot be written: not sent.
- The reference is Stripe's idempotency key (alone, without card or amount) and `metadata.renewal`, and iyzico's conversation id. A repeat of one attempt carries the same one.
- The daily run first asks about every held row (driver operation `renewal_result`), one waiting for the customer's confirmation too (its message may never have come; still waiting: nothing is written or mailed again), then charges. Paid: the order. Refused: the 1/3/7 days. No such charge, 35 minutes after it was sent and the customer still known there: back to its date and charged again. Refunded or another amount: unclear.
- A due row that still has the event (a run cut short) is asked about, not charged; Stripe's message about that very charge settles it too (`pg_subscription_renewal_awaits()`).
- An event no row waits for any more (cut after the row moved, paused or cancelled meanwhile): `subscriptions-service-unwell-hunt.md`.
- Not answered on a later day: the alert names the subscriptions, so staff can look before the 7 days end them (`subscriptions-held-renewal.md`). They settle one on its page: `subscriptions-held-settled-in-panel.md`.
- A charge sent before the update: Stripe is asked by number and time, iyzico cannot be.

## Whose renewal message is taken?
- A renewal message is taken only for the subscription it belongs to (`pg_subscription_renewal_message_about()`).

Tests: `tests/subscription_renewal_ask_test.php`. No run against the real services.
Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-held-renewal.md, docs/memory/commerce/subscriptions-provider-keys.md
