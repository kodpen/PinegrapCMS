---
name: counter-sale-pasted-list
description: Create Order takes a pasted list of codes and quantities (#19418): the window behind "Paste a list", which codes it reads, what a line answers, the order the products go in
module: counter_sale_list
---

## What does the list in Create Order do?
- "Paste a list" over the product box opens a window: one code and quantity a line, typed, pasted or scanned. "Check the list" reads it back with the products' names; "Add to cart" then puts them on the cart. The lines that were not taken stay in the box with their reasons.
- Owner (2026-12-26): the same box here and on the Order Form widget; one function reads both (`pasted-order-list.md`).

## Which codes does it read?
- ID / SKU, MPN, GTIN and barcode, of products on sale (`pg_counter_list_products()`). The site's box never asks the barcodes, as they are the shop's own.
- A code that is one product's code and another's barcode is refused and names both, as a scan is (`barcode-product-code-overlap.md`). A part of a name, which the product box takes with Enter, is not read here.

## What decides whether a product may go in?
- The till: `local_sale_product_refusal()` and `local_sale_add_quantity_error()` when it is read back, with what the cart holds already, and `local_sale_add_item()` as it goes in. No rule of its own, so it is neither looser nor stricter than one product added by hand: minimum and maximum are not asked at the till, a closed group is no matter for staff, a pre-order whose day is to come is refused (`counter-sale-preorder.md`).
- A product with a product form is added, and the reading says that the form is not filled in here.

## In which order do they go in?
- A product another one of the list requires goes first (`pg_counter_list_order()`): five kegs and five deposits stay five and five. Added after, the till would put one deposit there by itself and the list its five on top (`counter-sale-required-product.md`).

## Can something else be added than what was read?
- No: the reading has a key of its text, products and quantities; a changed text asks for a new reading, and so does a stock, product or cart that changed the result meanwhile.

## What does it cost?
- 500 lines of stock-tracked products, sandbox: 0.3 s to read, 2.3 s to add (`local_sale_add_item()` once a product).

Tests: `tests/counter_sale_list_test.php`. Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/commerce/counter-sale-keyboard-focus.md
