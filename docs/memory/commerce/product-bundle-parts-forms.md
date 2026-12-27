---
name: product-bundle-parts-forms
description: The product forms of a bundle's parts on an order line: how often each is asked, the column that keeps an answer with its part, the one reader, the three PRs, how far it is (#19159)
module: bundle_part_forms
---

## Which product forms does an order line ask when a set holds a personalised product?
- Owner (2026-12-24): the part's form is asked and its answers are kept with the part. The set's own form comes first, then each part's: a set of two engraved cups bought twice asks the cup's form four times. The set stays on sale.
- The carts do not ask yet: an order that goes by the step by step checkout completes without a notice.

## How is an answer kept with its part?
- `form_data.part_product_id INT UNSIGNED NOT NULL DEFAULT 0`, 0 for the line's own form. No index, added last. Not `product_id`: the table also holds every submitted form.
- Why not through `form_fields.product_id`: `pg_pb_apply_form_template()` deletes and makes again the fields of every product of a variant set whenever a field of the set's form is changed. The answers then point to no field, and two parts with a field of the same name cannot be told apart (tried on a sandbox).
- `quantity_number` (a TINYINT) counts within the part across the whole line. At most 100 per part of a line, more is refused as for one product (#20090), so sets times pieces in a set count.
- The control names need no part: `order_item_<line>_quantity_number_<n>_form_field_<field>` is unique, as a field belongs to one product.

## What does each PR do?
- First: the column, one reader that gives a line's forms by part in the set's order, and every place that shows a placed order. View Order alone says when an unshipped order's part was never asked; nothing is sent.
- Second: both Express Orders together, as the designed one posts to `express_order.php` too, whose required check would else stop a checkout that never drew the field.
- Third: both carts, the order preview, the check before payment and the limit of 100.

## How far is it?
- The first (#20184: the column, the reader, every page) and the second (#21743: both Express Orders, [[express-order-bundle-part-forms]]) are built. The carts and the limit of 100 are not.
- The step takes 0.04 s on a million rows (MariaDB 10.11 adds the column at once), 9 s where the table is copied. Cut while it copies, it runs again.

## Which code knows the part?
- `pg_order_form_parts($order_id)` is the one reader: a line's own form, then the parts in the set's order. `pg_order_line_part_forms()` gives a page what it draws. The set's contents are those the sale kept; a receipt is drawn before they are written and reads the product's.
- View Order, both prints, the receipts, the customer's order pages, the Pack screen, the order export, returns, the files of an order and the personal data export show a part's answers under its name. The API gives `part` (id and name) on an answer.
- `pg_order_line_product_form_fields()` and `pg_check_in_with_names()` read a line's own answers and leave the parts' out. Correcting an answer (View Order, the API) works on the line's own form only.
- A renewal, an exchange and "Send again" copy the column. Erasing a person goes by the order and takes all.
- `pg_order_parts_unasked_html()` is the line on View Order: paid or not, unshipped, under 90 days, a required part form with no answer.

## What must the third PR pass?
- `cart_action.php` takes a field of the line's own product only: `pg_pfu_unit_in_line()` takes the pieces of the part in one set as `$each`, which no caller gives yet, and `pg_pfu_cart_reset()` / `pg_pfu_reset_where()` the part last. `pg_bundle_line_forms()` gives draw and save the forms of a line. `pg_pfu_drop_units_above()` counts by part already.

## What names a part that was renamed or deleted?
- `order_item_components.product_title`, the name it was sold under: `order-line-product-title.md`. Its answers add "(no longer sold)" once it left the catalog.

Related: [[product-bundle-parts-told]], [[personalised-goods-hunt]], [[cart-product-form-file-field]]
