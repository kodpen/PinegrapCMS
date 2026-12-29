---
name: erp-line-product-code
description: The product's code (Product ID / SKU) under a line's name on the ERP papers and screens: the template field product_code, where it is read from, when a line prints none (#19416)
---

## Which papers print a product's code?
- The invoice, the return, the quote, the purchase order and the delivery note, in small type under the line's name (`lines` field `product_code`, `includes/erp/templates/`); so does the quote page a customer opens from a link (`erp_quote.php`).
- A shop's own saved template stays as it is: the field is in the placeholder list of the settings screen and in the head of the shipped templates; its heading is `label.product_code`.
- Before, two parts with nearly the same name could not be told apart on the paper (#19416, PR #19599).

## Where is the code read from?
- `erp_line_product_codes($rows)` (`includes/erp/document.php`): `products.name` of the lines' products, as it is today. A variant is a product of its own, so its own code prints. Nothing is stored on the line.
- So a paper drawn again after the code was changed prints the new code, and one whose product was deleted prints none. The kept PDF (`erp-document-archive.md`) stays as issued, one from before this field without a code.
- Never `products.code`: that column is the product's picture block (HTML), not its code.

## When does a line print none?
- `erp_line_code_shown($code, $description)`: no product, or the description says the code already (a product without a name is described by its code; a code typed into the text). A code of digits alone counts only as the whole description: a number in a name is a size or a count.

## How is it drawn?
- Also in "Return an Invoice", the card refund window of an order and what has arrived on a purchase order: each is filled in line by line, and two sizes of one product looked the same there (PR #23369).
- In the line editor (purchase order, invoice draft, quote opened again) the code stands under the product, as while it is picked: `erp_invoice_form_lines()` reads it, the row carries it as `data-erp-sku`, `updateHint()` of `erp_invoice_editor.js` writes it. The stock is not read for a saved line, so nothing is said of it until the product is picked again. Before, two sizes with one name looked the same there (#23451).
- 8 pt grey, `dir="ltr"` around the code, wrapping with the cell (`overflow-wrap: anywhere`). On screens `erp_line_code_html()`.
- The API gives it as `sku` on every line of an invoice, a delivery note, a quote and a purchase order.

Related: docs/memory/erp/erp-invoice-document-pdf.md, docs/memory/erp/erp-document-archive.md, docs/memory/erp/erp-document-template-css.md
