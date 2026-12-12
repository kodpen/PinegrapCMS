---
name: pick-pack-hunt
description: Bug hunt of pick and pack (2026-12-11): stale pick list after a cancel, untick place, a tick reopening a closed wave; bundles not picked as their products (#15115); what read clean
module: pick_waves
---

## What was fixed?
- A wave's screen (`pick_wave.php`) and printed pick list read the lines before the cancelled orders left (the sync ran in `pg_pick_wave_addresses()`, called after). The first open after a cancel listed the cancelled order's units. Now `pg_pick_wave_fresh()` syncs the leavers, then reads the wave; GET /pick-waves/{id} reads it the same way, so its status is fresh too.
- An unticked line went after every line still to pick: `data-pg-pick-place` was the row's index in the ticked list. `pg_pick_list_ticked()` now gives each line `place`, its index in shelf order.
- `pg_pick_wave_tick()` wrote the status without a guard; "Close the wave" takes no lock, so a tick landing as it closed set it back to Open or All picked. The UPDATE now leaves a closed wave alone, and the tick answers "This wave is closed."
- Tests: `tests/pick_waves_test.php` (place, the screens reading the fresh wave, the tick's guard).

## What was left?
- #15115: a bundle is listed on the pick list and on Pack as itself, with no shelf, not as the products in it (`order_item_components`); needs a decision.
- An address with a tracking number (label made before packing) still opens on Pack by its code: the label-first way of working, not a fault. "or pick an address" leaves it out, as built.

## What read clean?
- The pure rules (`pick_pack.php`): shelf sort, wave rule and ship-by day, leavers, totals, verdict order, pack state, count fixes, held units, card figures, `pg_pack_label_user_can()`.
- Make a wave under its lock, delete only without a packed or short pack, close; scan and Short… under the address lock; reopen; the Packing card's gate; `shipment_label.php`'s "Packing only" door; shelf address writes (`product_bins.php`); GET /orders/{id}/packs, POST /products/{id}/shelf.

Related: docs/memory/commerce/pick-pack.md, docs/memory/commerce/pick-pack-waves.md, docs/memory/commerce/pick-pack-rules.md
