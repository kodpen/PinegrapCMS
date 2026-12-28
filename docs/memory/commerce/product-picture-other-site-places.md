---
name: product-picture-other-site-places
description: What do the cart, orders, structured data, RSS feed, API and counter sale do with a product picture whose address is on another site? The gallery, the share picture, a GET sent back as a PATCH
module: seo, widgets_catalog, widgets_cart, widgets_express_order
---

## Where is a picture on another site drawn by its own address?
- Everywhere a product's picture is written: cart, Express Order, order receipt, View Order, the counter sale, Edit Product with its barcode label, the catalog widgets, the RSS feeds, the Product block, the share picture and the API's product answer.
- The printed order (`print_order.php`) works a picture out but prints none.
- Before (issue #19768, PR #19822) these places wrote the shop's address in front of it, so the picture was broken; a place that looks for a file left it out.
- `tests/product_picture_other_site_test.php` lists the files; a new place that writes a product picture goes into that list.

## Why is a picture on another site let past the checks for an open folder?
- The Product block (`pg_product_jsonld_image_value()`) and the feed's gallery (`_pg_product_rss_galleries()`) name only files every visitor opens, and no placeholder tile. An address on another site has no row in `files` and no folder: it is public by itself, so it goes through.
- The counter sale draws the placeholder for a file that is gone. It cannot know that of another site, so it draws the address.

## What is the share picture (og:image) of such a product?
- `pg_og_image_from_file_name()` gives the address, with no width or height: nothing is fetched to measure it.
- An address that ends in another kind of file (`.pdf`, `.svg`) is no share picture; one with no ending (`photo-1523?w=800`) is, as in the product feeds.

## What may the API's `images` hold?
- A GET names the picture by its own address, and the same list may be sent back in a PATCH: an address the product already has is kept as it is stored.
- An address the product does not have yet is still refused, as in the import: a new picture is a file of the Files library.

Related: docs/memory/commerce/product-picture-other-site.md, docs/memory/commerce/open-amount-donation-search-engines.md
