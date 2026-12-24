---
name: erp-shipment-date-from-facts
description: Which day an ERP invoice, delivery note or e-document states as the day of dispatch: only an address whose goods left has one; an unsent order's estimate is never taken
---

## Which day does a document made from an order state as the day of dispatch?
- Only an address whose goods left has one: a parcel that left, or units recorded as sent (`commerce/units-to-send.md`). An order nobody has sent gives no day, however long checkout's estimated `ship_tos.ship_date` has passed.

Related: docs/memory/erp/erp-shipment-date-follows-order.md, docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/units-to-send.md
