---
name: product-picture-text-shop
description: Where the shop prints a product picture's alt text (#21605): the reader, the pass by the picture's address, scripts, product data, share card, translation; what is left out
module: shop_pictures, product_picture_text
---

## How does the text reach every picture?
- `pg_shop_rows_pictures()`, which each list asks for its pictures, notes the products drawn (`pg_shop_pictures_note()`); `pg_shop_picture_texts()` reads the texts of all noted so far in one query, in the page's language.
- `pg_shop_html_with_texts($html)` puts them on the images by the picture's ADDRESS. It stands at two doors: every widget's finished markup (`_expand_system_widgets()`, `_civ_cross_sell_part_draw()`) and `render_layout()`; so an e-mail, a list inside a widget and a site's own layout file have them with no change.
- The classic system layouts (`get_catalog.php`, `get_search_results.php`, `get_catalog_detail.php`) and the waiting cart (`cart_held.php`) call it themselves.
- A new list of products: ask `pg_shop_rows_pictures()` and it has the texts.

## What does the pass replace?
- Only what the software writes by itself: no alt, the product's name, "Image 1 of 3" (a carousel, also the name of the link that opens the viewer), the alt of an image bound to the picture. An alt written by hand in a description stays.
- What stood there is kept in `data-pg-alt`, for the scripts. HTML without a text comes back byte for byte; before the update that adds the columns no query is made.
- Two products with one picture and different texts: the first drawn wins on that part of the page; a product page's own product comes first.
- A product group's picture has no text of its own.

## Which scripts swap a picture?
- `pg_civ_variants.js` (`picture_texts` beside `gallery`), `pg_catalog_choice.js` (`data-pg-picture-text` on a dot), `pg_product_view.js` (`data-pg-view-texts`, `texts`), `frontend.src.js` and `cross_sell.src.js` with their `.min.js` twins (`image_alt`). A picture without a text goes back to `data-pg-alt`, never keeps the one before.

## What leaves the shop with it?
- Product data: a picture with a text is an `ImageObject` (`url`, `caption`), one without its address as before. `og:image:alt` of a product page. `get_product` (`gallery[].alt`), `get_cross_sell_items` (`image_alt`), the picture loop of a product's code (`^^image_alt^^`).
- Google's, OpenAI's and the RSS feeds have no field for it.

## How is it translated?
- Owner type `product_picture` (owner id: the product), in the group "Products, product groups and offers": `pg_tr_product_picture_segments()`. Apart from `product`, so the shop's search finds no product by its pictures' texts.
- A saved product's job (`product:<id>`) takes them; `POST /products/{id}/image-details` opens one too. A deleted product's go with `pg_tr_uses_prune()`.
- The translation belongs to the wording, so a renamed file keeps it.

## What is left out?
- No change kind of the assistant writes a text (`ai_parity_writes.php`: owed).
- Create Product: a picture brought to one variant alone gets its text on that variant's Edit Product.

Related: docs/memory/commerce/product-pictures-order-alt.md, docs/memory/core/content-translation-uses.md
