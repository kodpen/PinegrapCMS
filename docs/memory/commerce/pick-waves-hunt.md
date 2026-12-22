---
name: pick-waves-hunt
description: Bug hunt of Orders › Pick waves (2026-12-18): a bundle counted as one unit (single-item wave, drawer, Units columns) fixed; what read clean, what was left
module: pick_waves
---

## What was fixed?
- A one-bundle address (one bundle line of three products) counted as one unit: "Single-item addresses only" let it into a single-item wave, and the drawer's "N addresses, M units match", the list's Units column, a wave's Addresses view, Pack's address list and GET /pick-waves counted the bundle as 1 while the Picking list listed its three products.
- Cause: `pg_pick_waiting_addresses()`, `pg_pick_wave_list()` and `pg_pick_wave_addresses()` summed `order_items.quantity`; the pick list expands bundles (`pick-pack-bundles.md`).
- Now each sums `pg_pick_units_sql()` (`includes/fn/pick_pack.php`): a line with `order_item_components` rows is their quantities summed times its units, a line without counts itself. Test: `tests/pick_waves_test.php`.

## What read clean?
- Access: all three screens call `pg_pick_validate_access()`; the order link only for `pg_pick_user_sees_orders()`.
- CSRF: Make, Delete and Close go through `validate_token_field()`; the tick's `ajax=1` post checks the session token with `hash_equals()`. The preview is a read-only GET.
- Escaping: every name, code, shelf, option, order number and wave name passes `h()`; the wave heading escapes the staff name. No untranslated text.
- One open wave per address: Make runs under `GET_LOCK`, and `in_wave` reads open waves only; a repeat click on "Make the wave" finds nothing left and makes no second wave.
- Cancelled orders leave the wave before its list, print or API read (`pg_pick_wave_fresh()`); an order not complete/exported, or still waiting for its payment (`cash-on-delivery-pick-pack.md`), never waits.
- A tick stores keys, not stock: a repeat or reload changes no stock. A closed wave refuses a tick.
- Array or missing `id` finds no wave (404), no PHP 8 warning; print view is light, escapes all, skips cancelled orders.
- A failed query inside `db()` stops the request (`pg_db_run()`), so the Make inserts need no `false` check.

## What was left?
- `pg_pick_wave_tick()` ignores `GET_LOCK`'s answer: after 5 s waiting it writes without the lock, so two phones ticking at that moment can lose one tick. Rare; not changed.
- "Close the wave" from the Addresses view returns to the Picking list (the form posts without `view`). A screen change; not taken here.
- The print lists an order's code once per address, so an order sent to two addresses prints its code twice.

Related: docs/memory/commerce/pick-pack-waves.md, docs/memory/commerce/pick-pack-bundles.md, docs/memory/commerce/pick-pack-hunt.md
