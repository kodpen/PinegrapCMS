---
name: cash-on-delivery-pick-pack
description: An unpaid cash-on-delivery order is picked, packed and listed under To ship before it is paid: the one wait condition behind the lane, the waves, Pack and the orders list, and its ship-by day
module: order_list, pick_waves, pack
---

## Can an unpaid cash-on-delivery order be picked and packed?
- Yes, while the SMS Messages card's `cod_code` event is on (`cash-on-delivery.md`). It is in the Operations Desk's To ship lane, joins a pick wave, opens on Pack and is under the orders list's To ship and in the main menu's Orders count.
- An unpaid bank transfer (event off) waits for its payment. An order on the ERP account does not, event on or off: `on-account-order-ships.md`.
- The Make a wave drawer and Pack's refusal of a code say "ready to be sent", never "paid".
- Symptom fixed (#17598): the order stood in the lane, but in no wave; Pack answered "No paid order waiting to be sent has this code." and To ship left it out.

## Where is the condition?
- `pg_order_payment_waits_sql($cod_on, $on_account_known)` (`includes/fn/order_list.php`, pure): `paid_at` is 0, the total is above 0 and the order is neither COD nor on the ERP account (`pg_order_on_account_sql()`). Read by `pg_order_list_quick_sql('to_ship')`, which the lane reads, and `pg_pick_payment_ready_sql()`; never write a `paid_at` test of your own beside picking, packing or To ship.
- `pg_pick_payment_ready_sql()` (`includes/fn/pick_waves.php`) adds the gift-card short and is read by `pg_pick_waiting_addresses()` (waves, Pack, the Packing card). A short pick's held units do not ask it: an unpaid order holds its units too (`pick-pack-short-count.md`).

## An order with nothing to pay (total 0)?
- Its `paid_at` stays 0, but it waits for nothing: it is in the lane, the waves, Pack and To ship, event on or off, and its ship-by day counts from the order date. Before, no wave and no pack ever took it.

## From which day does its ship-by day count?
- `pg_pick_payable_from()` (`includes/fn/pick_pack.php`): the paid moment, or the order date of an unpaid COD order, one on the ERP account or one with nothing to pay; then the method's handling days. The address's own ship date still wins.

## Where do the four places still differ?
- A gift-card short and a payment its service left pending: the lane, the waves, Pack and To ship leave them out.
- An unpaid COD order is under both Awaiting payment and To ship in the orders list, so the counts of the two filters overlap.
- The automatic label (`pg_shipment_label_auto_candidates()`) still starts from the paid moment: an unpaid COD order gets its label when its pack is checked (a service that does not collect is refused, `shipment-label-cod-not-collected.md`), or by Create Label.

## Where is it tested?
- `tests/cod_pick_pack_test.php`: one set of orders through the lane, the waves and Pack, and the list on SQLite, event on and off.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/pick-pack-rules.md, docs/memory/ui/dashboard-ops-ship-paid-only.md
