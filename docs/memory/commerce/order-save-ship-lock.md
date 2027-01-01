---
name: order-save-ship-lock
description: View Order's Save takes the order's ship mark lock (#19766): which saves wait, the busy sentence, every update_order() caller, one parcel spelled with spaces or hyphens
module: order_ship_mark, order_opened_earlier, shipping
---

## Why does Save on View Order take the ship mark lock?
- Import Tracking Numbers, `POST /orders/{id}/shipment` and "Mark as shipped" read, write and mail an order's parcels under one named lock per order (`pg_order_ship_mark_lock()`). Save read and wrote without it (#19766).
- Symptom: a Save that crossed one of them mailed the customer twice; or the number Save recorded was not in the list the other had read, and its write removed it.

## Which saves wait?
- Save builds its request first (`pg_order_opened_save_request()`). With no date, number or shipped quantity changed (`pg_order_ship_request_writes()`) it goes on without the lock: it writes nothing of a shipment.
- Otherwise it waits up to 30 seconds, reads the parcels and lines again, compares again, writes, queues the mail and unlocks. A refused field unlocks too.
- Still held after the wait: nothing is saved, the screen comes back as typed with `pg_order_ship_mark_busy_text()` ("… press Save again.").

## Which update_order() callers hold it?
`update_order()` takes the lock itself for a request that writes. A caller that decides from what it read (is it new, is it news to the customer) also takes it before that read.

| Caller | Before its read | Why |
|---|---|---|
| View Order: Save, "Mark as shipped" | yes | compares, mails |
| `edit_orders.php` "Mark Shipped Selected" | yes | mails |
| `workspace/change_order_ship.php` | yes | mails |
| `POST /orders/{id}/shipment` | yes | busy is 409 `shipment_in_progress` |
| Import Tracking Numbers | yes | the row is refused |
| `pg_panel_update_order()` (panel action) | write only | the request is the whole list, nothing is compared |
| `workspace/changes.php`, an order's Tracking Numbers | write only | sends no mail; compared with the proposal before the write, whose numbers go as `tracking_numbers_shown` |

Not through `update_order()`, no lock: ShipWorks, marketplace orders, label cancel, carrier tracking. Each writes or removes its own number, never a list.

## Why does a customer's cancel take it?
- `process_order_cancellation()` takes it inside the cancel lock when the customer cancels, and reads under it whether anything was handed over (#24156). Staff may cancel an order that left, so their cancel does not wait.
- Symptom: a parent cancelled on My Account while staff pressed "Mark as shipped": both succeeded, the goods were handed over, the money was owed back and the units went back into the stock.

## May the lock be taken twice in one request?
Yes: `pg_order_ship_mark_lock()` counts per order (`pg_order_ship_mark_lock_step()`); only the first take and the last unlock reach the database. Each take needs its own unlock.

## When are two spellings one parcel?
- `pg_shipment_number_key()`: lower case, no spaces, hyphens or invisible characters (`1Z 999 AA1` / `1z999aa1`, `AB 123 456 785 GB`). Save, `pg_shipment_record()`, `pg_shipment_prune()`, the import and the API compare by it; the row keeps its id and takes the last spelling.
- An exact match goes first, so two rows recorded as two before stay two until one is taken out.
- `pg_shipping_import_number_key()` drops spaces only: its SQL twin is in `order_payments_file.php` (statement upload).

## Why does a typed quantity not mail again?
A raised shipped quantity counts as a shipment. When the number typed beside it was recorded, and told, since the screen was opened, the request carries `quantities_told`: the units are that parcel's. A new number still mails.

Related: docs/memory/commerce/order-screen-opened-earlier.md, docs/memory/commerce/shipment-write-path.md, docs/memory/commerce/two-buyers-same-moment-hunt.md. Tests: `order_opened_earlier_test.php`, `order_ship_mark_test.php`, `shipping_test.php`.
