---
name: order-view-reverse-charge-note
description: The designed Order View names the reverse charge: the __order_vat_note value, its line beside the tax-exempt one, and what converting a classic view order page does with the note
module: widgets_entity_fields, layout_convert
---

## Where does the note come from?
- `pg_vat_customer_billing()`'s `note`, the sentence the classic receipt prints; empty on an order without a reverse charge.

## Does a page already designed show it?
- Not by itself: the designer adds the value "Reverse charge note" to it.

Related: docs/memory/commerce/eu-vat-customer-views.md, docs/memory/designer/widget-entity-fields-order.md
