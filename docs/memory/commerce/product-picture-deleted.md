---
name: product-picture-deleted
description: Does a product picture count whose file was deleted from the File Manager? No: the SEO check, "On Sale Without a Picture" and the warnings say the file was deleted
module: product_own_picture, product_pictures
---

## Does a picture count whose file was deleted?
- No. Architect (2026-12-24): a product picture whose file is gone from the File Manager is no picture, in the SEO check and in the products list's "On Sale Without a Picture"; one given as an address on another site (`http://`, `https://`) goes on counting.
- Why: deleting a file leaves its name on the product, so the shop showed a hole that no screen told of.

## When is a file gone?
- No `files` row has the name, or its row is in the Recycle Bin, by itself or inside a binned folder.
- Names are compared as the database does, without case or accents: that is how a visitor's address finds the file.
- A cover that is gone with a real picture in the gallery is a picture. Each variant has its own names, so each is judged on its own.
- A file in a private folder is not gone: a members' shop shows it to its buyers. The feeds and the marketplaces leave it out all the same (`pg_product_pictures_given()`, which leaves a placeholder tile out too), as they need an address everyone can open. Edit Product says so on its Pictures card, as a plain line and a "Not public" mark (`pg_product_pictures_closed()`): no warning and no count on the list, since such a shop keeps them so on purpose.
- A `files` row whose bytes are missing on the disk still counts: a list query never touches the disk.

## What does Edit Product draw for a deleted picture?
- Its head draws the box icon (`pg_product_picture_shown()`), the Pictures card's tile an icon with "File is gone", also for a file in a binned folder. The Preview column takes the first picture that is there. A row of "Variants to Create" hides a picture that does not load.
- The panel's lists draw the icon or empty place of a product without a picture (`docs/memory/commerce/panel-draws-no-deleted-picture.md`).
- A page of the shop draws a product without a picture too (`docs/memory/commerce/storefront-draws-no-deleted-picture.md`).
- The barcode label leaves its place empty (`docs/memory/commerce/barcode-label-data.md`).

## When does the "Not public" mark appear?
- When the screen opens. A private picture just chosen from the File Manager gets it after Save: the tile drawn in the browser (`pgPicsTile()`) does not know the folder's access.

## When does the SEO score follow?
- Deleting a file touches no product, so the nightly job (`seo_score_job.php`) queues every product and product group whose stored image check no longer fits (`pg_seo_refresh_pictures()`); opening the analysis reads it at once. A group is judged by its main picture alone.

## Why two wordings?
- "No picture yet" asks for a photo; "the file was deleted" asks for the old one to be put back from the Recycle Bin or replaced.

Related: docs/memory/commerce/product-own-picture.md, docs/memory/commerce/product-photos-renewed-hunt.md
