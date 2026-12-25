---
name: product-fields-printed
description: Which of a product's four custom fields the buyer's papers print (packing slip, Print Order): the tick per field in Site Settings, its config_text row, who asks it and who does not
module: product_fields_printed
---

## Which papers print a product's custom fields for the buyer?
- The packing slip (`print_packing_slip.php`) and Print Order (`print_order.php`, also opened from a counter sale), a column a field. Each asks `pg_product_field_printed($number)`: the field has a label and its tick "Print on the packing slip and the order" is on.
- Until then neither the setting nor the product form said that the fields print.
