---
name: payment-driver-iyzico
description: iyzico drivers (Iyzipay card, Pay With Iyzico redirect), their submit_order.php branch, the 3-D Secure return in the card's complete() (PR #1710), tests
---

## Which drivers are there?
- `iyzico` (card, gateway `Iyzipay`) and `pay_with_iyzico` (redirect, method `Pay With Iyzico`), one file, two prefixes, both `'settings' => 'config'`: the Ecommerce card's config columns (keys, mode, 3DS, instalment limit, protected currency, PWI switch); the card's only `_fields()` entry is the stored-card renewals switch.
- Card: `authorize` (direct payment or 3-D Secure start), `complete` (the 3-D Secure return), `refund`, `cancel`, and the store-run subscription operations (`subscriptions-iyzico.md`); capabilities installments, partial_refund, threeds, and `recurring` store while its one field (stored-card renewals) is on. PWI: `authorize`, `complete`, `refund`, `cancel`; installments, partial_refund.
- Requests carry the gateway code's values: CreatePaymentRequest (instalment price from RetrieveInstallmentInfo at the BIN; protected currency converts every amount at today's rate), CreateThreedsPaymentRequest, PWI initialize (base currency), AmountBaseRefund (view_order.php, fn/returns.php), Cancel (process_order_cancellation(), the amount check's void). Same visitor sentences and log lines, except a refused card payment (`payment-iyzico-refusals.md`).

## What if the protected currency has no rate?
- The card's `authorize` stops before any request ("Payment could not be initiated. Please try again."), and the Site Log says the currency has no exchange rate, check it under Currencies. Before (iyzico bug hunt) every amount converted to 0.00 and iyzico refused in words that named no cause. The renewals refuse it too (`subscriptions-iyzico.md`).

## How is the basket built?
- `pg_payment_iyzico_basket()`: the items always add up to `price` (`payment-iyzico-basket.md`).

## When is a card refund refused?
- When iyzico says the payment was taken in another currency than the order's amounts, or does not say: `payment-iyzico-refund-currency.md`. The protected currency's switch is not read for it. PWI (the order's currency) refunds without the question.

## How does submit_order.php use them?
- `commerce/payment-iyzico-checkout.md`: the driver branch, return modes, state, the removed inline code (PR #2770).

## How was it verified?
- `tests/payment_iyzico_test.php`, `tests/payment_iyzico_threeds_return_test.php`: a stand-in HTTP client records the posted JSON, compared with the gateway code's statements (`legacy_*()`), with canned answers. No shop or iyzico sandbox run.

Related: docs/memory/commerce/payment-iyzico-refund-currency.md, docs/memory/commerce/payment-iyzico-checkout.md, docs/memory/commerce/payment-drivers.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/order-cancellation-config.md, docs/memory/commerce/payment-driver-layer-decisions.md, docs/memory/commerce/iyzipay-sdk-php71-patch.md (the bundled SDK is patched for PHP 7.1)
