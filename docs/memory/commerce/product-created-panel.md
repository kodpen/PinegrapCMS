---
name: product-created-panel
description: Which panel screens announce product.created (Create Product, Duplicate, Duplicate Products) through pg_product_announce_created(), and why
module: ecommerce
---

## Who announces `product.created`?
- The API (`POST /products`), the Workspace's product, bulk and variant set creates, and since the product-editing bug hunt the panel: Create Product (`add_product.php`, one per product of a variant set), Edit Product's Duplicate (`duplicate_product.php`), Duplicate Products (`duplicate_products()`) and, since the product groups bug hunt, Duplicate Product Group's product copies (once each, after the tree is copied).
- The panel goes through `pg_product_announce_created($product_ids)` (`includes/fn/ecommerce.php`): one read of the names, then `pg_announce('product.created', {id, name})` per product, with the listeners, as the Workspace sends it.

## What did the user see before?
- A webhook subscribed to `product.created` and a flow started by "A new product was added" (`api/automation-contract.md`) never heard of a product made on the panel's own Create screen or copied there; only API and Workspace products reached them.

## What still sends nothing?
- `pg_catalog_variant_set_create()` and `pg_pb_create_product()` themselves: their callers announce (`commerce/catalog-variant-set-writer.md`). The product import and the WooCommerce import (`platform/import-woocommerce.md`) send no `product.created`.

Related: docs/memory/api/automation-contract.md, docs/memory/commerce/product-duplicate.md
