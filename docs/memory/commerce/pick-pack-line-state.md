---
name: pick-pack-line-state
description: What packers read about a line that is not in the shop (pre-order, back order) or not paid (a trial box): the one rule, each screen, what stays as it was
---

## Which function says what a line waits for?
- `pg_pack_line_states()` (`includes/fn/pack_line_state.php`), one row a line, a bundle one row a component: `waits` (units not in the shop), `preorder` (the day they ship, '' for a back order), `trial` (units nothing was paid for). The pick wave, the printed pick list, Pack, the packing slip and View Order all ask it.
- Waits: a line `pg_preorder_line_waits_sql()` names, with the product's day of today; else `pg_stock_waiting_owed()` of a product whose stock is counted. A bundle's components are put through the same two rules.
- The file is loaded by the screens, never by `functions.php`.
