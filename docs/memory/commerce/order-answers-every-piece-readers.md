---
name: order-answers-every-piece-readers
description: The order page, the receipt page and the order e-mail show every product form answer of an order line after the shop changed or switched off the product's form
module: product_form_pieces
---

## Does an order keep all its texts when the product's form changes later?
- Yes. My Account's order page, the receipt page and the plain text order e-mail count an order line's forms with `pg_product_form_pieces()`, in the system layout and in a page's own layout file: as many as the product asks for today, never fewer than the order was answered for, never more than the line's quantity.
- A form switched off, or a product deleted since, still shows what the buyer answered.
- Before, these pages counted by the product as it is today. An order of two engraved cups showed one text once the form was set to one per product, and none once it was switched off (#19162).

Related: docs/memory/commerce/personalised-goods-hunt.md, docs/memory/commerce/product-form-upload-order-readers.md
