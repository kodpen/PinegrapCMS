---
name: personalised-goods-hunt
description: Bug hunt of a shop that sells personalised goods (#19077, 2026-12-23): the text or picture of each piece from the cart to the prints and the orders CSV; fixed, read clean, left
module: product_form_pieces
---

## What was walked?
- An engraved cup with a form per piece (text, picture, date, time, choices, note) on a sandbox: the designed cart's save, the classic cart page, the order screen, the packing slip, the orders CSV, My Account's order page. Turkish letters, an emoji, `&`, `<` and quotes come through all of them whole.

## What happens to the text of a piece taken off the line?
- It goes with the piece: `pg_pfu_drop_units_above()` deletes every answer above the new quantity, not only the uploaded files. Before, the order screen, the CSV and the API listed three engravings for two cups.

- The designed cart takes no answer for a piece the line does not hold: a browser's Update still posts the boxes of the page drawn before.

## What does the designed cart's Checkout do with an empty required field?
- It keeps the shopper on the cart with "… is required." on the field, when the checkout is the step by step one (`pg_product_form_cart_missing()`). An express order asks for the form itself (`pg_product_form_asked_at_checkout()`).
- Before, nothing after the cart asked again: an engraved cup was sold without its text.

## How does the designed cart store a date and several choices?
- As the classic cart does: a date, a time and a date and time in ISO shape, one row a choice. Before, a date was a Unix number and the order screen printed "1802584800"; a cart saved then is put right by its next save, a placed order keeps the number.
- `pg_product_form_chosen()` reads both ways of storing choices when the form is drawn, also an option with a comma in it. Before, "Front" and "Back" came back as nothing or as the last one, and the next save lost the rest.
- A group with every tick taken off is emptied when another field of the piece was posted (`pg_product_form_clear_unposted()`); a form of check boxes alone keeps its ticks.

## How does the orders CSV print the answers?
- `pg_product_form_pieces_export()` prints a heading with every field answered on any piece, then one row a piece, each answer under its own field. A piece without an answer keeps its empty row: the third row is the third piece.
- Before, the heading came from the first piece alone. A picture given for the second cup only stood under "engraving" and its text under "note".

## How many pieces does an order show once the product's form has changed?
- `pg_product_form_pieces()`: as many as the product asks for today, never fewer than the order was answered for, never more than its quantity. The packing slip and the designed order page (`pg_sw_list_order_item_form_rows()`) use it. A form switched off or a deleted product still shows the answers.
- Before, a form set to one per product hid every text but the first, and the designed order page showed nothing for a form switched off.

## What read clean?
- The order screen names each answer by its stored name; the API gives each answer its piece (`unit`); deleting an order takes its answers and files; required fields on the classic cart and the express order.

## What was left?
- More than 100 pieces on a line are refused ([[product-form-line-quantity-limit]]). Returns: [[order-returns-pieces]]. Decision: a set that holds a product with its own form (#19159). A text corrected after the order: [[order-line-answers-edit]].
- The classic order page and the receipts count the pieces by what was answered too, since #19570 ([[order-returns-after-a-repair]]).
- A quantity lowered takes the last piece: the shopper cannot take the second of three texts out, only write over it.
- The export of several files (`orders.zip`) holds no product form answers at all.

Tests: `tests/product_form_pieces_test.php`, `tests/product_form_uploads_lowered_test.php`.

Related: docs/memory/commerce/product-form-uploads-hunt.md, docs/memory/commerce/variant-set-form-joins-and-orders.md, docs/memory/commerce/cart-product-form-file-field.md
