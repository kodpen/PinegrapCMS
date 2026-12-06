---
name: checkout-driver-keys-required
description: The checkout offers a redirect payment driver (PayTR, PayPal Checkout) only while it is switched on with every required key stored; Disconnect takes it off the checkout (#13893)
module: payments
---

## When does the checkout offer a redirect driver?
- Only switched on with every required key stored: `pg_payment_driver_offered($fields, $settings)` (pure, `tests/payment_methods_test.php`), listed by `pg_payment_checkout_driver_keys()` (method => key).
- `pg_payment_checkout_methods()`, `pg_payment_checkout_driver_methods()` and submit_order.php's "nothing to prepare" switch read that list, so every checkout screen agrees.

## Why?
- Disconnect on a driver's page of Connections (`pg_payment_settings_forget_keys()`) empties the keys and keeps `connect_apps.enabled`. Before #13893 the checkout went on offering the driver by the switch alone and the payment failed at the provider; the Disconnect confirm says it is no longer offered at checkout.
- Site Settings › Ecommerce shows the row as "Connect PayTR in Connections" in that state (#13889).

## What still reads the switch alone?
- `pg_payment_driver_methods(true)`: Launch journey's payment facts. Lists of stored values (order filter, report, legal documents) use `pg_payment_driver_methods()` with every driver.

Related: docs/memory/commerce/payment-method-lists.md
