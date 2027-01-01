---
name: api-product-long-texts
description: GET /products/{id} with include_texts gives a product's four long texts whole, text_lengths shows an answer an app cut; what in_stock looks at
---

## How does an application read a product's long texts?
- `GET /products/{id}?include_texts=true` (MCP: `products_get` with `include_texts` true), with `products:read`. Named as `include_html` of a mail. Without it the answer is as before; `GET /products` never gives them.
- Symptom: a connected application could send the four texts (PATCH, a change card) but not read them, so it wrote over what it had never seen.
- The values are the stored ones, never shortened; an empty text is `""`. What is read can be sent back with PATCH and changes nothing.

## And an answer too long for the reader?
- The site cuts nothing: an MCP answer is always whole JSON. An AI app may cut it on its own side, unseen by the site.
- So `text_lengths` (characters of each text) stands before the texts, which close the answer: a text shorter than its length was cut by the reader and must not be sent back. The parameter's description says it.

## What does in_stock look at?
- `GET /products`: the mark `inventory.out_of_stock`, not the number. A product that does not track stock is never marked, whatever its quantity; one on back order with nothing left is marked, though it still sells.
- `GET /inventory` (products that track stock): the number, at the location or in total; the mark plays no part.

Tests: `tests/api_product_long_texts_test.php`. Related: docs/memory/api/api-seo-block-stale.md, docs/memory/api/api-catalogue-writes.md
