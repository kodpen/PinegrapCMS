---
name: cash-on-delivery-pick-pack
description: An unpaid cash-on-delivery order is picked, packed and listed under To ship before it is paid: the one wait condition behind the lane, the waves, Pack and the orders list, and its ship-by day
module: order_list, pick_waves, pack
---

## Can an unpaid cash-on-delivery order be picked and packed?
- Yes, while the SMS Messages card's `cod_code` event is on (`cash-on-delivery.md`). It is in the Operations Desk's To ship lane, joins a pick wave, opens on Pack and is under the orders list's To ship and in the main menu's Orders count.
- An unpaid bank transfer (event off) and an unpaid order on the ERP account wait for their payment.
- With the event on, the Make a wave drawer and Pack's refusal of a code no longer say "paid".
- Symptom fixed (#17598): the order stood in the lane, but in no wave; Pack answered "No paid order waiting to be sent has this code." and To ship left it out.

## Where is the condition?
- `pg_order_payment_waits_sql($cod_on, $on_account_known)` (`includes/fn/order_list.php`, pure): `paid_at` is 0, the total is above 0 and the order is not COD. Read by `pg_dashboard_ops_shipping_paid_sql()`, `pg_order_list_quick_sql('to_ship')` and `pg_pick_payment_ready_sql()`; never write a `paid_at` test of your own beside picking, packing or To ship.
- `pg_pick_payment_ready_sql()` (`includes/fn/pick_waves.php`) adds the gift-card short and is read by `pg_pick_waiting_addresses()` (waves, Pack, the Packing card) and `pg_pack_held_rows()` (a short pick's held units).

## An order with nothing to pay (total 0)?
- Its `paid_at` stays 0, but it waits for nothing: it is in the lane, the waves, Pack and To ship, event on or off, and its ship-by day counts from the order date. Before, no wave and no pack ever took it.

## From which day does its ship-by day count?
- `pg_pick_payable_from()` (`includes/fn/pick_pack.php`): the paid moment, or the order date of an unpaid COD order or one with nothing to pay; then the method's handling days. The address's own ship date still wins.

## Where do the four places still differ?
- A gift-card short and a payment its service left pending: the lane counts them (`ui/dashboard-ops-ship-paid-only.md`); the waves, Pack and To ship leave them out.
- An unpaid COD order is under both Awaiting payment and To ship in the orders list, so the counts of the two filters overlap.
- The automatic label (`pg_shipment_label_auto_candidates()`) still starts from the paid moment: an unpaid COD order gets its label when its pack is checked (a service that does not collect is refused, `shipment-label-cod-not-collected.md`), or by Create Label.

## Where is it tested?
- `tests/cod_pick_pack_test.php`: one set of orders through the lane, the waves and Pack, and the list on SQLite, event on and off.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/pick-pack-rules.md, docs/memory/ui/dashboard-ops-ship-paid-only.md
