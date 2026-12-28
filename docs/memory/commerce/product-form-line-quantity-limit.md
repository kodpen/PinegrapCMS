---
name: product-form-line-quantity-limit
description: A cart line of a "One Form per Quantity" product holds at most 100 pieces; every door refuses more with one sentence, and a placed order over it says how many pieces have no text (#19158)
module: product_form_pieces, order_completion
---

## Why does a personalised line hold at most 100 pieces?
- Each piece has its own product form (the text engraved on a cup), and the cart, the order pages and the prints handle 100 forms (`pg_product_form_pieces()`). A line of 130 was charged for 130, nobody was asked for the text of pieces 101 to 130 and nobody was told; the designed cart drew all 130 and stored what was typed for pieces 128 to 130 under number 127, because `form_data.quantity_number` is a TINYINT.
- Architect (2026-12-24): more than 100 is refused with a message, as a gift card line does; no schema change.

## What is said, and to whom?
- The buyer: the product, the limit, "Lower the quantity and put the rest on a second order, or write to the shop." The staff (counter, Create Order, quotes, the API's orders): the same without writing to the shop.
- A second order, not a second line: `add_order_item()` joins the same product for the same recipient to the line that is there.

## Which helpers check it?
- `pg_line_quantity_refusal_text($product, $quantity, $reader)`: one reader for this limit and the gift card's, '' or the sentence. `pg_order_item_quantity_refusal()` is the same by cart line id, `pg_product_form_quantity_refusals()` for a list of lines.
- `$reader`: 'cart', 'quote' or 'staff' where a smaller maximum quantity or stock is checked next, so that limit speaks (`pg_product_form_smaller_limit()`); '' where nothing is.
- For 'staff' the stock is `local_sale_product_stock()`, the till's own location, as for a plain product (PR #20446). Before, it was the total: 150 pieces with 10 of 500 at the till were answered "put the rest on a second order" instead of "Only 10 in stock".
- `add_order_item()` writes nothing over the limit, returns false and records the sentence; the caller shows `pg_line_quantity_refusal_take()`.

## Which doors refuse it?
- The cart's add and quantity change (classic, designed, express order), the product and order form pages, `add_to_cart.php`, reorder, "order again", the counter, Create Order, `POST /orders` and quote creation.
- A cart quote made before the limit gives the cart 100 pieces.
- A cart filled before the limit: `submit_order()` asks to lower the quantity; what was typed stays, and `cart_action.php` writes no piece above 127.
- The classic cart and express order draw 100 forms of such a line: their save clears only the pieces they drew (`pg_pfu_cart_reset()` with `$keep_above`), so the texts of pieces above 100 stay until the quantity is lowered.

## Which lines does it not touch?
- A form asked once per line. A personalised product inside a set counts, sets times pieces: [[cart-bundle-part-forms]].
- A marketplace order: it is already sold, so it is written with any quantity. A subscription's renewal copies its line.

## What does a placed order over the limit show?
- "Pieces without their own details: 30 of 130" after the last form, on View Order, the printed order, the packing slip, the receipts and the buyer's order page (`pg_product_form_pieces_without_text()`); a custom layout gets it as an information field of the last form. Nothing old is changed.
- The designed order page and receipt (`pg_sw_list_order_item_form_rows()`, #20227) say it the same way: an information field without a label, the last row of the last form's `order.item_form_fields`. A layout whose information element was deleted does not draw it.
- An order nobody filled a form on (a marketplace order of 130) shows no form and no sentence among its lines, on View Order and on the designed page alike; the line at the top of View Order names its empty required fields ([[product-form-asked-before-payment]]).

Tests: `tests/product_form_line_quantity_test.php`.

Related: docs/memory/commerce/gift-card-line-quantity-limit.md, docs/memory/commerce/personalised-goods-hunt.md
