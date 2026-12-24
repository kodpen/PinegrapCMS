---
name: assistant-screen-fill-product
description: The assistant fills Add Product and Edit Product: which key each field has, the variants as one field of axes and rows, what Undo brings back, what stays with the person
module: assistant_panel
---

## What is filled on the product screen?
- Every field of the form `#pg_pb_form` the watch reads, by the ways of `assistant-screen-fill-writer.md`: name, price, stock, groups and categories as chips, pictures by file id, shipping zones.
- The variants are one field: the axes with their options and a row a variant. The product builder draws them through its own functions; `variants_json` is never written.
- Nothing is saved or pressed: the person saves.

Related: assistant-screen-fill.md, assistant-screen-fill-writer.md
