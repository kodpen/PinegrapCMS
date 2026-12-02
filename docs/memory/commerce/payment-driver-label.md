---
name: payment-driver-label
description: pg_payment_driver_label(): a driver's label, '' for an empty or unknown key; the order screen's cancel and refund texts and the Commerce settings read it (issue #13053)
module: payments
---

## How does a screen name an order's payment driver?

`pg_payment_driver_label($key)` (`includes/fn/payments.php`, beside `pg_payment_driver()`) answers the driver's label, or `''` when the key is empty or names no installed driver. `pg_payment_driver()` itself answers `null` for those keys; never index its answer directly.

## Who reads it?

- The order screen's cancel window: `driver_label` of `pg_order_cancel_effects()` ("This will void the payment via …").
- The order screen's refund window: "This will refund the specified amount via …".
- Commerce settings: the payment methods line names a driver-based card gateway by it.

## Can an empty label reach a sentence?

No. The void line is written only when `pg_order_cancel_payment_plan()` gets a cancel driver, the refund window only when `pg_payment_refund_driver()` found one, and the settings line only for a key `pg_payment_driver_for_gateway()` took from the driver list. The empty answer only stops the PHP warning.

## What did it fix?

Issue #13053: an order placed without a gateway (no cancel driver) logged "Trying to access array offset on null" in `view_order.php` on every view of the order screen, on every PHP from 7.4 (seen on 8.6). The screen itself was unchanged. Test: `tests/payment_driver_label_test.php`.
