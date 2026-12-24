---
name: product-form-line-quantity-limit
description: A cart line of a product whose form is "One Form per Quantity" holds at most 100 pieces; every door that writes a line quantity refuses more with one sentence (#19158)
module: product_form_pieces
---

## Why does a personalised line hold at most 100 pieces?
- Each piece has its own product form (the text engraved on a cup), and the cart, the order pages and the prints handle 100 forms (`pg_product_form_pieces()`). A line of 130 was charged for 130, nobody was asked for the text of pieces 101 to 130 and nobody was told; the designed cart drew all 130 and stored what was typed for pieces 128 to 130 under number 127, because `form_data.quantity_number` is a TINYINT.
- Architect (2026-12-24): more than 100 is refused with a message, as a gift card line does; no schema change.

## What is the buyer told?
- The product, the limit and the way out that is true in every shop: put the rest on a second order, or write to the shop.

## Which lines does it not touch?
- A product whose form is asked once per line, and a personalised product inside a set (#19159).

Tests: `tests/product_form_line_quantity_test.php`.

Related: docs/memory/commerce/gift-card-line-quantity-limit.md, docs/memory/commerce/personalised-goods-hunt.md
