---
name: cash-on-delivery
description: Which order is cash on delivery (COD, Kapıda Ödeme): one rule, pg_order_is_cod(), read by the SMS code, the Operations Desk's To ship lane and the Geliver label
module: cash_on_delivery
---

## Which order is cash on delivery?
- `pg_order_is_cod($payment_method, $on_account, $event_on)` in `includes/fn/cash_on_delivery.php` (pure): payment method `Offline Payment`, not put on the ERP account (`orders.erp_on_account`, the checkout's `On Account`), while the SMS Messages card's `cod_code` event is on. SQL twin: `pg_order_is_cod_sql()`.
- Architect (2026-12-19, agent channel message 4374): one pure function (PR #16918) is the rule the SMS code, the Operations Desk and Geliver all read; no schema change, no mark on the order. It builds on #2670 (`workflow/decisions-made-messages.md`) and holds together with the owner's 4316 (Geliver collects on delivery) and 4318 (an unpaid bank transfer is not in To ship, #16887).
- The event is read from its stored switch (`pg_cod_event_on()`), never `pg_sms_ready()`: an SMS provider that goes down must not turn waiting COD orders into bank transfers. The texted code keeps its own readiness (`platform/sms-codes.md`).

## What is left to collect?
- `pg_order_cod_remainder($order)`: `orders.total` until `paid_at` is set, plus `gift_card_short`; never below 0. `orders.total` is already net of gift cards and store credit; amounts are read with `round()`.

## Who reads the rule?
- The SMS code at checkout: `pg_sms_cod_applies()` (`platform/sms-codes.md`).
- The Operations Desk's To ship lane: an unpaid COD order waits to ship (`ui/dashboard-ops-ship-paid-only.md`).
- Geliver: the order's first outbound label collects the remainder (`commerce/carrier-label-geliver-cod.md`).

## What is the known limit?
- Nothing is written on the order, so switching `cod_code` on or off changes how orders already waiting read. The SMS Messages card says so under the event: while it is on, unpaid Offline Payment orders count as cash on delivery, stay in "To ship" and are collected on delivery by Geliver.
- Not covered: the order screen still names an unpaid one "Awaiting bank transfer"; the unpaid bank transfer sweep (`ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS`, `pg_offline_payment_cancel_sql()`) may cancel an unshipped COD order; Basit Kargo and the other drivers never collect.

## What happens when a real COD payment method comes?
- A COD payment method (ENUM value, payment pages, ERP `KAPIDAODEME`) is a plan of its own. Then only `pg_order_is_cod()` and its SQL twin change; the readers stay.

Related: docs/memory/platform/sms-codes.md, docs/memory/ui/dashboard-ops-ship-paid-only.md, docs/memory/commerce/carrier-label-geliver-cod.md
