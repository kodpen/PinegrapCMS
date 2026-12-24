---
name: shipment-counts-lines
description: Which order lines a reported parcel counts as sent (tracking number file, POST /orders/{id}/shipment): what a pack closed "Short" left out stays unsent, a later parcel counts the rest
module: shipping_import, order_ship_mark
---

## Which lines does a reported parcel count as sent?
- `pg_shipping_sent_items_read()` (`includes/fn/shipping_import.php`), used by the file import and `POST /orders/{id}/shipment`: every line of the address in full, a gift card, a download and a bundle like any other.
- An address whose pack was closed "Short" (`order_packs.status` 2): the units in `missing` stay unsent, so the order stays in the Unshipped filter, the shipping report and the dashboard. The same product on two lines: the last line stays short. A bundle that misses a component is not sent.
- A quantity already counted is never lowered.

## When does a later parcel count the rest?
- When the short pack's units are counted already, or the customer was told of a parcel recorded after the pack was closed short. A pack closed short with nothing scanned has no box of its own, so its first parcel is that later one.
- An API list that is no longer than the numbers the customer was told of corrects a number: it counts nothing more once anything is counted.
- "Finish the pack" empties `missing`: the next parcel counts everything.
