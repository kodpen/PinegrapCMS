---
name: shipment-method-carrier
description: One reader (pg_shipment_methods) names the carrier of an address's shipping method for every place that shows a parcel; why the marketplace link differs
module: shipping
---

## Which carrier does a parcel show when its row names none?
- The carrier chosen on the shipping method (`shipping_methods.carrier`) when the store knows it, else what the method's code spells, else the site's default, else the number's shape. The row's own link and carrier always come first (`pg_shipment_view()`).
