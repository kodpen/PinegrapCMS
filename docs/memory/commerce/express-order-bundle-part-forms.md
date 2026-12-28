---
name: express-order-bundle-part-forms
description: Both Express Orders ask the product forms of a set's parts: where each form is drawn, how often, which posted field is taken, how an answer keeps its part, what it costs
module: bundle_part_forms
---

## Where does an Express Order ask the form of a product inside a set?
- Under the set's own form, one part after the other in the set's order, titled "Part: Form name" ("Part" where the form has no name), with the count a line's own form has. The system layout, a custom layout and the designed page all do, and post to `express_order.php`.
- `pg_bundle_order_part_forms($order_id)` reads what the sets of the order ask as they are now, one query a page for all lines. A part asks when its product has its form on with a product field in it. A product listed twice is one part, its pieces added.
- `pg_bundle_line_forms($line, $parts)` turns a line into the forms it asks, each a line of its own: draw and save both loop over it, so the code of a line's own form serves the parts. It gives a line without parts back as it is.

## How does a custom layout get them?
- A layout prints one form `number_of_forms` times under one title. `pg_bundle_line_forms_joined()` therefore gives a line with parts one field of the type `information` that holds every form, each drawn by `templates/product_form.php`; no layout has to be changed. A set with its own form too has one more frame around them.
- The template's `file upload` case prints only what the caller gives as `file_html`. The page gives it for every line; a product's own File Upload field reaches old layout files too (`cart-product-form-file-field.md`).

## How often is a part's form asked?
- Sets times pieces in a set, or once a line where the form is asked once. More than 100 pieces of a part are refused where the quantity is written, and once more at the submit ([[cart-bundle-part-forms]]).

## Which posted fields are taken?
- Only those of the set's own form and of the forms the parts ask now: the save goes over the fields it reads by product, never over the posted names. Another part's field, a field on the wrong line and a piece the line does not hold are ignored (tried on a sandbox, confirmed 1, 2026-12-26).
- Every INSERT writes the part, and `pg_pfu_cart_reset(…, $part)` clears one form of the line. An error names the part and the field.
- `pg_bundle_part_answers_gone_drop()` runs before the save: answers of a part the set holds no more, or whose form is off, go with their files.

## What does it cost?
- Three to five queries a page more, the same for one line and for 20 (sandbox, 2026-12-26, confirmed 1). A page with no set runs one more.

Pinned by `tests/bundle_part_forms_asked_test.php`.

Related: [[product-bundle-parts-forms]], [[cart-bundle-part-forms]], [[cart-product-form-file-field]]
