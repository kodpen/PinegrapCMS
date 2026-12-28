---
name: payment-refunds
description: Money back through payment drivers (PRs #873, #903): the order's driver for the order screen's refund and the cancellation's void, log_name, the outcome lines
---

## Which driver took an order's payment?
- `pg_payment_provider()` (`payment-provider-of-order.md`): the driver the order records, whatever gateway the store has now.
- `pg_payment_order_driver($method, $gateway = null)` only says who takes a new payment: a card → the driver of the Payment Gateway value, any other method → its redirect driver. The checkout uses it.
- Owner, 2026-10-20 (PR #903): card orders are voided on cancel too; a redirect method's order is refunded through its own driver. Before, the refund followed only the gateway and a card order was never voided.

## What does the order screen refund through?
- `pg_payment_refund_driver($order)` (the orders row): the order's driver when it defines `refund` and its keys are stored; `pg_payment_provider_refund_offer()` adds the window for a provider without keys.
- view_order.php shows the Refund button and `#payment-refund-modal` (post `submit_payment_refund`) when that driver exists, the order has a `transaction_id`, is not `cancelled`/`incomplete` and has money left (`total - refunded_amount`). Title and note name the driver's `label`.
- The post (`includes/fn/order_refund.php`, shared with the Site API, `api/api-refund-through-service.md`): same checks and ERP line amounts, then `pg_payment_call($key, 'refund', [orders row, hundredths, order_items rows])`.
- The attempt is committed first (`order-refund-attempts.md`). The answer's `log` lines are written, a failure shows `error` (the driver's sentence); success writes `refunded_amount`, `order_refunds.transaction_id` = `refund_reference`, the `Refunded … for order #N.` line and, on a full refund, the cancellation with no void (`order-status-moves.md`).
- The ERP line dialog (includes/erp/order_refund.php, `payment_refund_*` ids) only works out the amount.

## Which driver voids a cancelled order's payment?
- `pg_payment_cancel_driver($order)`: the order's driver when it defines `cancel` and its keys are stored; none (legacy gateway, PayPal, Offline) → `REFUND ACTION REQUIRED`.
- Whether it is asked, for the cancellation and the cancel dialog alike: `pg_order_cancel_payment_plan()`, commerce/order-cancel-refunded-payment.md. The driver gets the orders row re-read after the UPDATE, `cancellation_reason` = the new reason (iyzico's description).

## What does the cancellation record and log?
- `pg_payment_cancel_outcome($order_id, $transaction_id, $answer, $service)` (pure): the driver's `log` lines first, then one of
  - `Auto-refund SUCCESS via <service> — order #N (payment <ref>).` → `refunded`, ref = `refund_reference` or the transaction id;
  - `Auto-refund FAILED via <service> — order #N. MANUAL REFUND REQUIRED. Gateway message: <raw.message or (no message)>`;
  - `Auto-refund EXCEPTION — order #N. MANUAL REFUND REQUIRED. <message>` when `raw.exception` is set (pg_payment_call() caught it).
  Both failures → `manual_required`.
- `<service>` = `pg_payment_log_name($key)`: the definition's optional `log_name`, default `label`. Both iyzico drivers say `iyzico` (`iyzico-one-name.md`).
- A failure's `raw.message` is the service's own words (`''` when none); with `raw.exception` set it is PHP's text, for the log (pg_payment_call(), iyzico refund's unreadable body: PR #1260).

## What stays outside?
- Nothing.

## How was it verified?
- `tests/payment_refunds_test.php`: requests through `pg_payment_call()` against a stand-in for iyzico's HTTP client, compared with the statements the old view_order.php and process_order_cancellation() blocks used (`legacy_refunds_*()`), and the outcome against the old log lines (success, refusal with or without a message, no answer, exception). A throwaway sandbox (iyzico unreachable), no iyzico sandbox.

Related: commerce/payment-provider-changed-hunt.md, commerce/payment-drivers.md, commerce/payment-driver-iyzico.md, commerce/order-cancellation-config.md
