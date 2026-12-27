---
name: cart-bundle-part-forms
description: Both carts ask the product forms of a set's parts, no order is paid without a required answer, a line holds at most 100 pieces of a part, what it costs (#19159)
module: bundle_part_forms, bundle_piece_limit
---

## Where does a cart ask the form of a product inside a set?
- Under the set's own form, one part after the other in the set's order, titled "Part: Form name", as both Express Orders do. Draw and save go through `pg_bundle_order_part_forms()` and `pg_bundle_line_forms()`: one set of rules for four pages.
- The classic cart loops over the forms of a line; a custom layout gets them as one information field (`pg_bundle_line_forms_joined()`); the designed cart adds blocks (`pg_bundle_item_part_form_blocks()`), each with a `key` of its own, so its lists do not mix piece 1 of a part with piece 1 of the line.
- A line that asks a part's form does not join another when it comes back from "Saved for later" (`part_form` in `pg_cart_restore_joins()`).

## Which posted fields does the designed cart take?
- `cart_action.php` reads posted names, so each is checked: a field of the line's own product, or of a part the set holds now (`pg_bundle_posted_part_form()`), and a piece the line holds, 100 at most. Another line's part, another order's line, any other field and a piece too many are ignored (tried on a sandbox, confirmed 1, 2026-12-27).

## Where is an order without a required answer stopped?
- The Checkout press of both carts, with "Part: Field" in the message (`pg_product_form_cart_missing()` gives the lines' own fields, then the parts').
- `submit_order()` asks the parts once more, before anything is charged and never on a payment's return: a cart filled before its parts were asked, or a part put into the set since. The message links to the cart.
- A line's own required field is checked by the step by step checkout at the Checkout press alone, not by `submit_order()`.
- Answers of a part taken out of the set go at the next save or submit (`pg_bundle_part_answers_gone_drop()`).

## How many sets may a line hold?
- Sets times pieces of one part: 100, for a part asked once a piece. `pg_bundle_quantity_refusals()` is called by the readers of [[product-form-line-quantity-limit]], so every door that refuses 101 engraved cups refuses 51 sets of two. A form asked once a line, and a set whose parts ask nothing, have no such limit.
- A set with more than 100 of such a part in it cannot be ordered at all, and the message says so. A saved quote brings what fits.
- A smaller maximum quantity or stock speaks first, as for one product.

## What does it cost?
- What the sets hold is read once a page. 20 lines of sets with two forms (60 forms): designed cart 200 to 204 queries, classic 171 to 219, custom layout 176 to 220; classic preview 139 to 147, custom 144 to 268, designed 174 to 298 (sandbox, confirmed 1, 2026-12-27).
- The rise is the readers that read each form by itself (`get_form_info()`, `get_form_review_info()`), as for a line's own form. A cart without such a set runs one or two queries more and its page is byte for byte the same.

Pinned by `tests/cart_bundle_part_forms_test.php`.

Related: [[product-bundle-parts-forms]], [[express-order-bundle-part-forms]], [[product-form-line-quantity-limit]], [[cart-product-form-file-field]]
