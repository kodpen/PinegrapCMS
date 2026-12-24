---
name: shipment-method-carrier
description: One reader (pg_shipment_methods) names the carrier of an address's shipping method for every place that shows a parcel; why the marketplace link differs
module: shipping
---

## Which carrier does a parcel show when its row names none?
- The carrier chosen on the shipping method (`shipping_methods.carrier`) when the store knows it, else what the method's code spells, else the site's default, else the number's shape. The row's own link and carrier always come first (`pg_shipment_view()`).
- Symptom (#19652, PR #19819): a parcel saved while its method had no carrier, the carrier chosen on the method afterwards. View Order linked it to that carrier; the buyer, the e-mail, the SMS, the API and the printed order gave no link, or one to a carrier the number's shape fits (11 digits: UPS). A parcel saved after the choice stores the carrier on its row.

## Who reads the method, and how?
- `pg_shipment_methods($ship_to_ids)` (`includes/fn/shipping.php`): one query for all the addresses given, answers ship_to id => what `pg_shipment_view()` takes as its method. Call it once, before the loop over addresses or parcels. The rule itself is `pg_shipment_method($carrier, $code)`, pure.
- Readers: View Order, the printed order, the buyer's classic order page (both layouts), the Order View widget, shipping e-mails, SMS and WhatsApp, the parcel lookup, the API and the webhooks, a delivery problem's drawer, the carrier a bulk payment's fee names, the carrier a return's approval starts with.
- A new place that shows a parcel never passes `ship_tos.shipping_method_code` to `pg_shipment_view()`; the test looks for it.

## What about the odd cases?
- Joined by the method's id: two methods with the same code keep their own carriers. A deleted method, or one whose carrier the store no longer knows, leaves the code the address kept.
- An address that is gone has '' and address 0 (goods not shipped) no entry; nothing is asked for an order without addresses.
- Before the carrier column's step only the code is read.

## Why does the marketplace link differ?
- `mp_sync_shipment_link()` still reads the code alone and reports only a carrier named for the parcel. A link once reported cannot be taken back, and a carrier chosen on the method later was not said of a parcel saved before. Such a parcel waits until its carrier is chosen on View Order (`trendyol-own-carrier-shipping.md`).

## How do a list, its filter and a report read it?
- The delivery problems list and its carrier filter, `GET /shipments/problems` and its `carrier`, the carrier scorecard with `GET /reports/delivery`, the nightly summary and the hourly problem pass name the same carrier as the screens above.
- A custom layout a site saved before 2026.11.0 calls `get_shipping_tracking_url()` with the code itself (`classic-order-page-parcels.md`).

Test: `tests/shipment_method_carrier_test.php`.

Related: docs/memory/commerce/order-view-tracking-link.md, docs/memory/commerce/shipment-write-path.md
