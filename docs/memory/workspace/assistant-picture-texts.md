---
name: assistant-picture-texts
description: An assistant proposes the alt texts of a product's pictures (field image_alts): the card, many products, Undo, which pictures have none, looking at a site's picture
module: product_picture_text
---

## How is the alt text of a product's picture changed from the Workspace?
- With the field `image_alts` of the change kind `product` (`ws_change_types()`): an object of file name => text, "" takes a text off. `includes/workspace/product_picture_texts.php` reads, pairs, checks and shows it; callers load it.
- Only the pictures whose text differs are kept in the change, so a text written on another picture leaves the change standing; one written on the same picture makes it stale.
- It is written by `pg_product_images_write()` alone, as the product screen and `POST /products/{id}/image-details` write it: one line, 255 characters. A longer text is refused, not cut. The file's own Description is never touched.
- A picture the same change adds with `images` can have its text too, on a new product as well. A picture drawn in a talk is kept under another name when applied; its text follows it.
- A saved text opens the "translate on save" job of the product.

## What does the card show?
- A row for each picture: the small picture, the old text, the new one, "No alt text" where it is taken off. Row keys `picture` and `about`, drawn by `workspace.js` (`changeBeside()`) and `pg_assistant_cards.js`.
- A picture other products show says how many. A text belongs to one product, so theirs stay. It is counted once, as the card is made: no index holds a picture's name (51 ms with 15,200 products showing it).

## Can the person who pressed Apply take it back?
- Yes, for 7 days, when the change writes texts alone: `ws_agent_undo_texts()`. With another field beside them there is no such Undo, as for any product change a person applied.

## How do many products get texts at once?
- `propose_bulk_change` with operation `picture_texts` and rows of `{id or sku, image_alts}`, on the card of `bulk_pictures.php`: every picture has its row, the x on a product's first row takes the product out. At most 100 products and 200 pictures a card.
- A product whose named texts changed after the card was made keeps them and is named. The card has no Undo, as no bulk change of products has.

## How is "which product pictures have no alternative text" answered?
- `GET /products?without_alt=true` (MCP `products.list` too); `image_details` says which picture, with an empty `alt`. Pinegrap AI reads it as `read_site` kind `products_picture_no_text`; `read_record` of a product gives every picture with its text.

## Does the assistant see the picture it writes about?
- `view_image` takes `file`, the name of a picture on the site, beside `message_id`. Only a picture visitors can see (`public_image` of the picker), since everyone in the channel reads what is said of it. At most 4 pictures go with one request; the field's words tell the model to leave out one it did not see.

Test: `tests/workspace_product_picture_texts_test.php`. Related: `commerce/product-picture-text-shop.md`, `commerce/product-pictures-order-alt.md`, `product-pictures-card.md`, `workspace-product-reach-change.md`
