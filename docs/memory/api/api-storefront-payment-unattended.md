---
name: api-storefront-payment-unattended
description: A storefront API order paid on iyzico's own page whose shopper never comes back: the general job asks iyzico and completes it; when it asks, when it lets go, when the staff are told
module: storefront_payment_unattended
---

## Who completes an order paid on iyzico's page when nobody comes back?
- The general job, part `storefront_payments` (`job.php`): iyzico sends the site no message for such a payment, so the site asks. `pg_storefront_payments_run()` completes it by the function the shopper's return uses, `pg_storefront_payment_back()`, under the order's payment lock: a return and the job at the same moment place it once.
- Only orders of the API: `orders.checkout_page_id` is 0 (`pg_order_placing_figures()` writes it). The website's checkout is not touched.

## When is iyzico asked?
- 5, 15 and 36 minutes, 1, 2, 4, 8 and 24 hours after the start (`PG_STOREFRONT_PAYMENT_STEPS`). One question makes up for the steps missed while the job was down. At most 5 a run, none started after 20 seconds, the longest overdue first.
- The step each payment was asked at is kept in `config_text`, row `storefront_payments_asked` (JSON, id of the `iyzipay_3ds_state` row => step), written before the question. No table was needed.

## Why does it look first?
- `earlier()` lets go of a payment iyzico calls FAILURE even while the page is open, where the shopper may try another card. So the job asks `look()`, which only reads; before 35 minutes nothing but a paid answer is acted on.
- After that an unpaid page opens the cart again: the mark goes, the stock hold ends.

## What if iyzico does not answer?
- The order waits and the cart stays 409. At the 24-hour step the staff get the operations alert and the questions end; the shopper's return or the next confirm still asks.
- A paid order that could not be completed, or money that could not be given back, is told at once.

## Why not when the application reads the cart?
- Completing makes the order's gift cards, which a call of the application makes none of (`api_storefront_cart_hold()`).

## What does it cost?
- One query a run when none waits, and no file loaded. 27 ms over 59,000 orders and as many `iyzipay_3ds_state` rows (confirmed 1, 2026-12-30).

## Tests?
- `tests/storefront_payment_unattended_test.php`. Related: docs/memory/api/api-storefront-payment-page.md, docs/memory/commerce/payment-iyzico-lost-answers.md
