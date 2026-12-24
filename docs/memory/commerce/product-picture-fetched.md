---
name: product-picture-fetched
description: What happens to a product picture given as an address on another site, by Import Products or the Site API? The general job fetches it into Files: waiting list, place, failures
---

## What happens to an address on another site?
- Architect (2026-12-24): it is fetched into Files, never linked: a picture of another site can be changed or taken away there, and a supplier's file came in without pictures.
- Import Products (`image_name`) and the Site API (`images` of products_create and products_update) write the product first and put the address on the product's waiting list; the general job fetches it with `pg_import_media_fetch()`, the content import's fetcher and its guards. There is no second fetcher here.

## Where do the waiting addresses stand?
- A `config_text` row for each product, `product_pictures_<id>` (JSON), read by its name. No table and no column was added. The row goes when nothing of it waits or failed, and with its product.
- Which file an address became stands in the import's own `import_items`, with `import_id` 0: the same address is one file for every product, and is not fetched again while the file is in Files.

## When does the product show the picture?
- When it is stored: it takes the place the address had among the pictures. Until then, and when it fails, the product keeps the pictures it has; no page is given an address.
- A product that holds an address of another site from an old import keeps it, also when that address is sent again.

Related: docs/memory/commerce/product-picture-other-site.md, docs/memory/platform/import-media.md
