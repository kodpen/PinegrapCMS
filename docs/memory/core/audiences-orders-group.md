---
name: audiences-orders-group
description: The "Orders" contact group the checkout puts every buyer into: found by its id in config_text (orders_contact_group_id), so a rename keeps it; what a deleted group and an older second group do
module: audience_doors
---

## How does the checkout find its "Orders" contact group?
- `pg_audience_orders_group_id()` (`includes/fn/audience_doors.php`), called by `submit_order.php`, `billing_information.php` and `express_order.php`. The id is the `config_text` row `orders_contact_group_id`; `pg_audience_orders_group_choice()` (pure) decides.
- An id is stored and the group exists: that group, whatever its name. No id: the first group named "Orders", else the first one named as the site's language says it (`lang('Orders')`, "Siparişler"), else a new one; its id is stored.
- A new group takes its name in the site's source language (`pg_site_lang()`), not in the language of the buyer's page; before, a Turkish site got an English "Orders" between its own groups. A group that exists is never renamed.
- The stored group was deleted: a new group is made and its id stored, also when another group has that name. Contact groups have no Recycle Bin: Delete removes the row.
- A group turned into one filled by rules stays the stored one; `pg_audience_door_join()` then adds nobody by hand.

## Why by id?
- It was looked up by the name "Orders": once the group was renamed, the next order made a second "Orders" group and the buyers were split between the two (decision: `workflow/decisions-made-product-297.md`).

## What about sites that already have two?
- Both stay and nothing is merged; no upgrade step. The first checkout stores the id of the one named "Orders", and buyers go on into that one.

## Why is the answer kept for the request?
- `express_order.php` runs `submit_order.php` in the same request, and `pg_config_text()` still answers with the id read before the save: a deleted group would be replaced twice.

## Tests?
- `tests/orders_contact_group_test.php`: the decision, and that the three files look up no group themselves; the group made in the site's language and found by either name.

Related: docs/memory/core/audiences-door-join.md, docs/memory/data/config-table-no-varchar.md
