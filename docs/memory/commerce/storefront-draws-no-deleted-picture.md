---
name: storefront-draws-no-deleted-picture
description: How a page of the shop draws a product picture whose file was deleted: none, or the first of the gallery that is there; asked once a page; which pages ask, the page cache (#20405)
module: shop_pictures, product_own_picture
---

## How does a page of the shop draw a product's picture?
- As a product without a picture when the file is gone from the File Manager (`product-picture-deleted.md`): the classic pages leave the picture out, a designed page's Image element draws its no-image picture.
- With another picture in its gallery the product has one: the first that is there stands in for the main one, and is not drawn a second time in the gallery. A product group has its main picture alone.
- A picture in a private folder and an address on another site are drawn. A `files` row whose bytes are missing on the disk is not looked at.

## Which function does a page ask?
- All in `includes/fn/shop_pictures.php` (loaded by `functions.php`); what is gone is decided in `product_own_picture.php` alone.
- A list: `pg_shop_rows_pictures($rows, $id_key)`; `''` as the key for rows that are product groups without a `type`.
- An order's lines: `pg_shop_order_pictures($order_id)` before the loop over the recipients, then the line's `product_id`.
- A product or group page: `pg_shop_item_pictures($cover, pg_shop_gallery($id, $is_product), $is_product)`; its Code box with a picture loop: `pg_shop_code_with_pictures()`.
- One name: `pg_shop_picture($name, $product_id)`; one sent out of the shop (share picture, Mailchimp): `pg_shop_picture_given()`, rows `pg_shop_rows_pictures_given()`, without placeholder tiles.
- A new page that draws `products.image_name` does the same; `tests/shop_deleted_pictures_test.php` names the pages.

## Which pages ask?
- Classic: catalog (items, featured and new, the group's Code box), product page and its variants, site search, order form, cart, Express Order, shipping method, order preview, order receipt (page and e-mail), My Account's order view, cross-sell (`get_cross_sell_items()` asks once for all items).
- Designed: catalog listing and its groups, product page with variants and gallery, bought together, bundle contents, cart, cart link, checkout, order view, search results, order form, wishlist, a form's product reference, an account's cart shown before the sign-in.
- Beside the pages: `get_product` of `api.php`, Open Graph picture, `?rss=true`, the external API's `images` of products and `image` / `images` of product groups, MailChimp's products. JSON-LD and the shopping feeds were right before: they give public files only.
- E-mails of abandoned carts, back in stock and review requests carry no product picture; there is no compare or recently viewed page.

## What does it cost?
- Two queries a list (its files, the placeholder tiles), none when no product has a picture of this site; three more when a main picture is gone (the gallery of those products, then its files). A classic catalog page went from 142 to 145 queries, a cart of nine lines from 171 to 178.

## What does a visitor see on a page kept in the cache?
- Moving a file to the Recycle Bin, deleting it and putting it back raise `config.page_cache_generation` (`explorer_recycle_delete`, `explorer_recycle_restore`), so the next view is drawn new. The bin renames the file and the restore gives its name back, so the picture returns by itself. A CDN in front keeps its copy until its lifetime ends.

Related: docs/memory/commerce/product-picture-deleted.md, docs/memory/commerce/panel-draws-no-deleted-picture.md
