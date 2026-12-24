---
name: product-picture-other-site
description: How is a product picture given as an address on another site (a CDN) drawn and sent? As it is, through pg_product_picture_url(): feeds, marketplaces, API, e-mails, pages
module: product_pictures, asset_version, product_feeds
---

## What address does a product's picture have?
- `pg_product_picture_url($name, $base)` is the one answer: a file of the site gets the site's address in front, an address on another site goes out as it is. Every place that writes `products.image_name` or a `products_images_xref` name into an address calls it, or `pg_file_page_address()`, which asks it and adds the version to the site's own files.
- Never write `PATH . encode_url_path($image_name)` again: `https://cdn.example.com/bag.jpg` became `https://shop.example/https%3A//cdn.example.com/bag.jpg`.

## Which text is an address on another site?
- `http://`, `https://` and `//cdn.example.com/…`, which goes out as `https:`.
- A space, a Turkish or an Arabic letter in it is encoded once; what is encoded already stays (`%20` never becomes `%2520`).
- `data:`, `javascript:` and the like have no address: ''.

## Who can still hold one?
- Products of an import made before `pg_products_import_picture_cell()`: today's import refuses the address (`product-file-every-week-hunt.md`), and so does the API's `images`, unless the product has it already.

## Is the picture looked at?
- No. The software asks nothing of the other site, so a picture that is gone there is still sent.

Related: docs/memory/commerce/product-picture-deleted.md, docs/memory/commerce/product-own-picture.md, docs/memory/commerce/product-feeds.md
