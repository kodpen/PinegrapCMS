---
name: product-attribute-kinds-classic-page
description: The classic product page (Catalog Detail page type) draws a shopper's choice by its attribute's kind: dots, small pictures, buttons over the select that is still posted
---

## How does the classic product page draw a color, a swatch or buttons?
- `get_catalog_detail.php` gives the kinds to `software.init_product_attributes()` (`frontend.src.js`), which draws the options over the select; the select stays the field that is sent.

Related: docs/memory/commerce/product-attribute-kinds-model.md, docs/memory/commerce/product-attribute-no-thanks.md
