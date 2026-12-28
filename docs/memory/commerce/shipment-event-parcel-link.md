---
name: shipment-event-parcel-link
description: Which parcel an order.shipped event's tracking_url opens (the one announced, whoever announces it) and why order.delivered keeps the address's first link
module: shipping
---

## Which parcel does the order.shipped event link to?
- The one it announces. Whoever announces it hands the new numbers to `pg_shipment_mail_fields($ship_to_ids, $new_numbers)`: the order screen, the API and the tracking number file through `update_order()`, a marketplace's parcel (`mp_order_apply_tracking()`) and ShipWorks (`shipworks.php`).
- `tracking_numbers_text` and `carrier_name` still cover every parcel of the address; the list `tracking_numbers` of the last two holds the new number alone.
- Before (#20793) a marketplace's or ShipWorks' second parcel was announced with the first parcel's link, so a flow's message opened the wrong page.

## And order.delivered?
- It and its e-mail speak of the whole address (`pg_shipment_delivered()`), so they name no new number: the link is the first parcel's that has one.

Tests: `tests/shipment_new_parcel_link_test.php`.

Related: docs/memory/commerce/shipment-mail-fields.md
