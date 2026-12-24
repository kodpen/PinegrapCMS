---
name: product-bundle-parts-forms
description: The product forms of a bundle's parts on an order line: how often each is asked, the column that keeps an answer with its part, the three PRs, how far it is (#19159)
---

## Which product forms does an order line ask when a set holds a personalised product?
- Owner (2026-12-24): the part's form is asked and its answers are kept with the part. The set's own form comes first, then each part's: a set of two engraved cups bought twice asks the cup's form four times. The set stays on sale.
- Seen on a sandbox before the work: the classic cart and the classic Express Order do not ask, and the order completes without a notice. The designed cart and Express Order were not tried; they are tried before the second PR is cut.

## How is an answer kept with its part?
- `form_data.part_product_id INT UNSIGNED NOT NULL DEFAULT 0`, 0 for the line's own form. No index, added last, old rows untouched, `baseline.sql` in the same PR. Not `product_id`: the table also holds every submitted form.
- Why not through `form_fields.product_id`: `pg_pb_apply_form_template()` deletes and makes again the fields of every product of a variant set whenever a field of the set's form is changed. The answers then point to no field, and two parts with a field of the same name cannot be told apart (tried on a sandbox).
- `quantity_number` (a TINYINT) counts within the part across the whole line. At most 100 per part of a line, more is refused as for one product (#20090), so sets times pieces in a set count.
- The control names need no part: `order_item_<line>_quantity_number_<n>_form_field_<field>` is unique, as a field belongs to one product.

## What does each PR do?
- First: the column, one reader that gives a line's forms by part in the set's order, and every place that shows a placed order. View Order says in one line when an unshipped order from before has a part whose required form was never asked; nowhere else, nothing is sent.
- Second: both Express Orders together, as the designed one posts to `express_order.php` too, whose required check would else stop a checkout that never drew the field.
- Third: both carts, the order preview, the check before payment and the limit of 100.

## How far is it?
- Nothing is built. The column waits for its turn on the migration file; the reader and the asking need it. The PR's body says how long the step ran on a large table on MariaDB and MySQL 8.0, and that it can be run again when cut.

## Which code must know the part?
- Placed orders: `view_order.php`, `print_order.php`, `print_packing_slip.php`, `get_order_receipt.php`, `get_order_receipt_in_plain_text.php`, `get_view_order_screen_content.php`, `pg_sw_list_order_item_form_rows()`, `pg_order_export_product_forms()`, `api_order_item_answers()`.
- `pg_order_line_product_form_fields()` and `pg_check_in_with_names()` read a line's own answers: they must leave the parts' out.
- `pg_subscription_renewal_answers_sql()` names its columns: it must copy the new one.
- `pg_pfu_cart_reset()` empties the whole line, and `pg_pfu_unit_in_line()` and `pg_pfu_drop_units_above()` count by the line's quantity: a part has its own count. A part's file follows the rules of a product's own.
- The API's order creation and a marketplace order ask nothing; the API's answer names the part.

## What is still open?
- A part that left the catalog keeps its answers under the name stored on the order, marked as no longer sold. `order_item_components` stores the product's id and pieces but no name, so where the name comes from is to be proposed first.

Related: [[product-bundle-parts-told]], [[personalised-goods-hunt]], [[cart-product-form-file-field]]
