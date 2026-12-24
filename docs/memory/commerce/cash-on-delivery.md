---
name: cash-on-delivery
description: Which order is cash on delivery (COD, Kapıda Ödeme): one rule, pg_order_is_cod(), read by the SMS code, the Operations Desk's To ship lane and the Geliver label
module: cash_on_delivery
---

## Which order is cash on delivery?
- `pg_order_is_cod($payment_method, $on_account, $event_on, $hands_over)` in `includes/fn/cash_on_delivery.php` (pure): payment method `Offline Payment`, the order hands goods over (`pg_order_hands_over()`), not put on the ERP account (`orders.erp_on_account`, the checkout's `On Account`), while the SMS Messages card's `cod_code` event is on. SQL twin: `pg_order_is_cod_sql()`; of an orders row: `pg_order_row_is_cod()`.
- An order that hands no goods over is a bank transfer, never cash on delivery: `cash-on-delivery-goods.md`.
- Architect (2026-12-19, agent channel message 4374): one pure function (PR #16918) is the rule the SMS code, the Operations Desk and Geliver all read; no schema change, no mark on the order. It builds on #2670 (`workflow/decisions-made-messages.md`) and holds together with the owner's 4316 (Geliver collects on delivery) and 4318 (an unpaid bank transfer is not in To ship, #16887).
- The event is read from its stored switch (`pg_cod_event_on()`), never `pg_sms_ready()`: an SMS provider that goes down must not turn waiting COD orders into bank transfers. The texted code keeps its own readiness (`platform/sms-codes.md`).

## What is left to collect?
- `pg_order_cod_remainder($order)`: `orders.total` until `paid_at` is set, plus `gift_card_short`, less what was received on the order's ERP invoice (`pg_order_erp_received()`, the gift card's own settlement left out, #17593) and what went back on its return invoices (`returned`, `pg_order_erp_returned()`, #19390; the label does not hand it over yet, #19406); never below 0. `orders.total` is already net of gift cards and store credit; amounts are read with `round()`.

## Who reads the rule?
- The SMS code at checkout: `pg_sms_cod_applies()` (`platform/sms-codes.md`).
- The Operations Desk's To ship lane: an unpaid COD order waits to ship (`ui/dashboard-ops-ship-paid-only.md`).
- Geliver: the order's first outbound label collects the remainder (`commerce/carrier-label-geliver-cod.md`); a driver that does not collect asks first (`shipment-label-cod-not-collected.md`).
- Pick waves, Pack and the orders list's To ship: the same wait as the lane (`cash-on-delivery-pick-pack.md`).
- The order screen and the printed order: "Payment on delivery" through `pg_order_offline_unpaid_label()`; the unpaid bank transfer sweep leaves COD orders out (`erp/erp-awaiting-transfer-orders.md`).

- The ERP: the invoice's payment method and the time its invoice is not overdue (`erp/erp-order-paid-invoice-open.md`).

## What is the known limit?
- Nothing is written on the order, so switching `cod_code` on or off changes how orders already waiting read. The SMS Messages card says so under the event: while it is on, unpaid Offline Payment orders with goods count as cash on delivery, stay in "To ship" and are collected on delivery by Geliver.
- Only a driver that declares `collects` (Geliver) collects. With any other, the order's first outbound label is refused `cod_not_collected` until a person confirms on the order screen or the API; it is then made without collection and says so (`shipment-label-cod-not-collected.md`, #17119).

## What happens when a real COD payment method comes?
- A COD payment method (ENUM value, payment pages) is a plan of its own. Then only `pg_order_is_cod()` and its SQL twin change; the readers stay.

Related: docs/memory/platform/sms-codes.md, docs/memory/ui/dashboard-ops-ship-paid-only.md, docs/memory/commerce/carrier-label-geliver-cod.md
