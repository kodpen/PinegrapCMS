---
name: product-picture-fetched
description: What happens to a product picture given as an address on another site, by Import Products or the Site API? The general job fetches it into Files: waiting list, place, tries, failures
module: product_picture_fetch
---

## What happens to an address on another site?
- Architect (2026-12-24): it is fetched into Files, never linked: a picture of another site can be changed or taken away there, and a supplier's file came in without pictures.
- Import Products (`image_name`) and the Site API (`images` of products_create and products_update) write the product first and put the address on its waiting list. `pg_import_job_tick()` of the general job fetches with `pg_import_media_fetch()`, the content import's fetcher and its guards (`import-media.md`); the import screen does a first portion of 10 seconds. There is no second fetcher here.
- The supplier feeds fetch at once when they make a product, by the same request, redirects and rule for the kind (`pg_import_media_get()`, `pg_import_media_picture()`).
- The variant sets call refuses an address, as before, and so does a server without curl: the import names the rows, the API answers that no such file is in Files.

## Where do the waiting addresses stand?
- A `config_text` row for each product, `product_pictures_<id>` (JSON), read by its name. No table and no column was added. The row goes when nothing of it waits or failed, and with its product.
- Which file an address became stands in `import_items`, with `import_id` 0: the same address is one file for every product, and is not fetched again while the file is in Files.

## When does the product show the picture?
- When it is stored: it takes the place the address had among the pictures. Until then, and when it fails, the product keeps the pictures it has; no page is given an address.
- A picture changed by hand while one waits stays; the fetched one joins the gallery.
- A product copied while a picture waits takes the waiting list with it (`pg_product_pictures_fetch_copy()`, all three ways to duplicate): the original and the copy get the one file. A deleted product's row is dropped by the next job run, whichever way it was deleted.
- A product that holds an address of another site from an old import keeps it, also when that address is sent again.

## Which answers fail?
- At once: 404 and the like, an address inside the network, a page named .jpg, a cut or damaged picture, a kind not every browser shows. The bytes say the kind, not the name: a WebP named .jpg is stored as .webp.
- No answer, 429 and 5xx are asked three times, at least ten minutes apart, for two days at most. A site that gave no answer three times in a row is left alone for ten minutes, so a dead one does not use the job's time up.

## Who sees what waits and what failed?
- The products list says how many products wait and names each failed address with its reason, with "Try again" and "Clear the list". A failed one is forgotten after 30 days.
- The API's product carries `images_pending`: `url`, `state` (`waiting`, `failed`), `reason`. A failed address sent again in `images` is asked again.
- Measured on 2,000 rows with a local supplier: 19 seconds in the import, 17 more in one job run.

Related: docs/memory/commerce/product-picture-other-site.md, docs/memory/platform/import-media.md
