---
name: erp-waybill-per-address
description: An order sent to several addresses takes one delivery note for each (erp_waybills.ship_to_id): which lines enter, when a second note is refused, how the invoice is tied, the API's ship_to_id
---

## How many delivery notes does an order take?
- One open note for each shipping address (`ship_tos` row) that has a line; the pair is `erp_waybills.order_id` + `ship_to_id`. It holds only that address's lines, and a line that is not shipped enters none.
