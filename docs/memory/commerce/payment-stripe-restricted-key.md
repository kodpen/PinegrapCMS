---
name: payment-stripe-restricted-key
description: Restricted Stripe key (rk_): every endpoint the driver calls with the permission it needs, the list in the help of Secret Key, what a missing permission does, what a trial must show
module: payments
---

## Which permissions does the key need?
- One list in code: `pg_payment_stripe_key_permissions()` (`includes/payments/stripe.php`); the help of Secret Key on Stripe's Connections page prints it. Codes, not the Dashboard's labels: Stripe's "Search by resource or endpoint" takes a code.
- Every shop: `payment_intent_write`, `charge_write` (refunds too), `payment_method_read`, `balance_read`.
- Subscriptions also: `customer_write`, `payment_method_write`, `setup_intent_write`, `checkout_session_write`. Write includes read..

## Which call needs which?
| Call | Used by | Permission |
|---|---|---|
| POST `/v1/payment_intents` | checkout, BLIK, renewal | `payment_intent_write` |
| GET `/v1/payment_intents` | lost renewal | `payment_intent_read` |
| GET `…/{id}` | bank return, earlier payment, void, message, renewal settled by hand | `payment_intent_read` |
| POST `…/{id}/cancel` | void, cancelled order | `payment_intent_write` (T) |
| POST `…/{id}/confirm` | renewal the bank asks about | `payment_intent_write` (T) |
| POST `/v1/refunds` | refund, void | `charge_write` (T) |
| GET `/v1/refunds` | lost refund | `charge_read` |
| POST `/v1/setup_intents`, `…/{id}/cancel` | card saved, nothing charged | `setup_intent_write` (T) |
| GET `…/setup_intents/{id}` | its bank return | `setup_intent_read` (T) |
| POST `/v1/customers` | first subscription payment, card moved from another service | `customer_write` |
| GET `/v1/customers/{id}/payment_methods` | renewal, cancel | `payment_method_read` |
| GET `/v1/payment_methods/{id}` | `setup_intent.succeeded` | `payment_method_read` |
| POST `…/{id}/detach` | card replaced, cancel | `payment_method_write` |
| POST `/v1/checkout/sessions` | card update, new card | `checkout_session_write` |
| GET `…/sessions/{id}` | new card's result | `checkout_session_read` |

- Source: docs.stripe.com/keys/permissions-reference (2026-12-30). (T) = to be tried: the page has no row for the call, the code is its sibling rows'.
- No Tax, Terminal or webhook permission: the driver calls none of them. Saving the keys calls nothing, so a missing permission shows only in use.
- Stripe (classic) calls only POST `/v1/charges` (no row either; `charge_write`, T).

## What does Stripe's documentation not say?
- Whether an expanded object needs its read: `payment_method`, `latest_charge.balance_transaction` (`balance_read`), `setup_intent.payment_method`. Listed for that.
- Whether a refused expansion of POST `/v1/payment_intents` is refused before or after the charge. After would be money taken on an order the driver calls refused.
- Whether `confirmation_token` needs `confirmation_token_read`, BLIK's `payment_method_data` `payment_method_write`, or `customer` on an intent or session more than the list.

## What does the driver do with an rk_ key?
- The box takes `rk_test_` / `rk_live_`; mode and links read its prefix.
- A missing permission is 403. Renewal: not sent, `raw.keys` `refused`. Bank return: the order waits. Refund, cancel: Stripe's words to the staff. Renewal whose card list is refused: the stored card is charged, not a newer one.
- Left as found: at the checkout the visitor reads Stripe's own 401/403 sentence about the key.

## What must a trial show? (test mode, the key with the list only)
- Card with and without 3-D Secure, BLIK, refund, cancelled order, Authorize mode; subscription: first payment, saved card, renewal, card update, cancel. No 403 in the key's request log.
- The same payment without `balance_read`: refused, and was a payment made?
- A key made as an agent's key may hold refunds for approval (docs.stripe.com/keys): choose another use.

Tests: `tests/payment_stripe_key_permissions_test.php` (a call the list does not name fails).

Related: commerce/payment-driver-stripe.md, ui/connections-stripe-page.md
