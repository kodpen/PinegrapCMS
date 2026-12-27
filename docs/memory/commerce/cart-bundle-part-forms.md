---
name: cart-bundle-part-forms
description: The classic and the designed cart ask the product forms of a set's parts, the order preview shows the answers, no order is paid without a required one, at most 100 pieces of a part a line (#19159)
module: bundle_part_forms
---

## Where does a cart ask the form of a product inside a set?
- Under the set's own form, one part after the other in the set's order, titled "Part: Form name", as both Express Orders do ([[express-order-bundle-part-forms]]). Draw and save go through `pg_bundle_order_part_forms()` and `pg_bundle_line_forms()`: one set of rules for four pages.

Related: [[product-bundle-parts-forms]], [[express-order-bundle-part-forms]], [[product-form-line-quantity-limit]], [[cart-product-form-file-field]]
