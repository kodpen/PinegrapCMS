---
name: variant-set-form-joins-and-orders
description: A variant set's product form after the set was sold: a product that joins the set gets the form (pg_variant_set_form_joined()), an old order keeps the answers of a form written anew or a deleted field
module: variant_set_members, content
---

## Does a variant added later get the set's form?
- Yes. Every way into a set calls `pg_variant_set_form_joined($group_id, $product_ids)` (`includes/fn/variant_set_members.php`) for the products that were not in it: Create and Edit Product (group box), Edit Product Group, Duplicate Products, the Catalog Manager's paste and "Add to group", the Workspace's product group change, `POST /products`, `PATCH /products/{id}`, `POST /product-groups/{id}/products`. A new way in calls it too.
- Before, the form was written on the members only when a field changed: a size added later was sold without it and the shopper was never asked.
- The members that were there are not touched: their fields keep their ids, which open carts hold.
- `pg_variant_set_form_replaced()` (pure): the product's fields from an earlier set, and its own fields that share a name with one of the set's, give way. A duplicate of a member brings the whole form as its own fields; kept, the next change of the set's form asked everything twice. Other fields drawn on the product alone stay.
- A set without form fields changes nothing on the product.

## What happens to the answers on old orders when the form changes?
- `pg_pb_apply_form_template()` deletes and writes the copies on every field change, so an answer's `form_data.form_field_id` names a row that is gone.
- `pg_product_form_answers_matched()` (`includes/fn/content.php`, pure) matches an order line's answers to today's form: by id, else by the stored name (case aside) when that field has no answer of its own, else as a row of its own after the form's fields, titled with the stored name. A field deleted on a single product is covered too.
- Its readers: `get_submitted_product_form_content_with_form_fields()` (My Account's order, receipt, order preview, packing slip), `get_form_review_info()` for `product_form`, and the designed order page's form list (`pg_sw_list_order_item_form_rows()`).
- Before, those printed the label with an empty answer, the packing slip too; View Order in the panel reads by the stored name and was right.

## What is left?
- A shopper with the product in the cart while the form changes is asked for the answer again.

Tests: `tests/product_form_answers_matched_test.php`, `tests/variant_set_members_test.php`.

Related: docs/memory/commerce/variant-set-form-template.md, docs/memory/commerce/form-fields-zero-id-query-trap.md
