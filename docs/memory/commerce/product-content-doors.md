---
name: product-content-doors
description: A product's content (250 g, 0.75 l) in Import and Export Products, the products API and MCP, the storefront cart API and on an assistant's change card: what each door takes, empties and refuses
module: unit_price
---

## Where can a product's content be written beside its own screen?
- Import Products, `POST /products` and `POST /products/{id}`, and an assistant's change card. One rule for all of them: `pg_product_content_parse()` in `includes/fn/unit_price.php` (#19491).

Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/unit-price-shop-window.md, docs/memory/core/export-import-columns.md
