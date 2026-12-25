---
name: order-view-reverse-charge-note
description: The designed Order View names the reverse charge: the __order_vat_note value, the has_vat_note flag, the starter's two lines, and what converting a classic view order page does with the note
module: widgets_entity_fields, layout_convert
---

## Where does the note come from?
- `pg_sw_entity_order_read()` takes it from `pg_vat_customer_billing()`'s `note`, the sentence the classic receipt prints; empty on an order without a reverse charge, also when only the tax-exempt box was ticked.
- The value is "Reverse charge note (VAT id confirmed by VIES)" (`__order_vat_note`) under "More order details"; "Show only when" offers `has_vat_note`, set by `pg_ov_layout_flags()`.

## What does a new Order View page show?
- The Billing Address card of the editor's starter ends with "Tax-exempt" (`is_tax_exempt`) and the note (`has_vat_note`), each drawn only on an order it is true for. The starter had neither line before.

## Does a page already designed show it?
- Not by itself: the designer adds the value. The shipped design templates that draw their own order view tree do not carry the line; those that take the editor's starter do.

## What does converting a classic view order page do?
- `_pg_lc_view_order_map()` maps `!empty($vat_note)` to the flag and `h($vat_note)` to the value; before, the note was reported as dropped.

Tests: `tests/widget_entity_fields_test.php`, `tests/view_order_layout_test.php`, `tests/layout_convert_test.php`.
Related: docs/memory/commerce/eu-vat-customer-views.md, docs/memory/designer/widget-entity-fields-order.md
