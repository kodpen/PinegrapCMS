---
name: preorder-classic-pages
description: The pre-order note on the classic shop pages, catalog to receipt and order page (#20020): where it stands, preorder_label in a layout file, the chosen variant, the converter, the mails
module: preorder
---

## Which classic pages say that a product is a pre-order?
- Catalog (cards, the top, Featured and New items), Catalog Detail, Order Form, Shopping Cart, Express Order, Shipping Method, Order Preview, Order Receipt, View Order and Search Results, drawn by the page's own code or by the starter layout. Before #20020 none did: a buyer paid without reading that the goods come later (#20027).
- The words are the widgets' (`pg_preorder_label()`, [[product-preorder]]; "available from" for what is not shipped, [[preorder-not-shipped]]): nothing once the day has passed or stock is in.
- Pick lists say it behind the name (`pg_preorder_list_text()`): the drop-down order form, a group's products on Catalog Detail, Quick Add of the cart and Express Order.

## Where does the note come from?
- `pg_preorder_label_rows($rows, $id_key)` puts `preorder_label` on every row of a list with one query (`'product_id'` on order lines); a product group's row gets '', its id is not a product's.
- Receipt and View Order: `pg_preorder_order_labels($order_id)`, line id => note by `pg_preorder_order_line_label()`, so a line keeps the day it was sold with, or names the day its goods were put off to while it waits (`preorder-ship-dates.md`).
- `pg_preorder_note_html()` prints `<div class="preorder_label">` in bold; no colour class, the site's theme sets the text's colour.

## What does a page with a layout file of its own do?
- Its file is not changed. The sample site's files say it on a new installation only. A file can print `$item['preorder_label']` (`$product['preorder_label']` on an order form, `$preorder_label` on Catalog Detail): plain text, through `h()`.

## How does the note follow a chosen variant on Catalog Detail?
- The attribute script (`software.init_product_attributes()`, `frontend.src.js` and the hand-patched `frontend.min.js`) writes the matched product's `preorder_label` into the first `.preorder_label`, and empties it while several match. The element is therefore always printed there, empty for a group.

## What does the converter make of it?
- The widget's own value: `__preorder_label` (catalog, catalog detail, order form) or `__item_preorder_label` (cart, express order, order view); its condition is kept, an empty text shows nothing.
- The Search Results widget: `__result_preorder_label` (its default layout places it; the shipped templates' search cards show no price and no note).
- The Order Form, Express Order and Order Preview widgets got the value with #20020 (Order Preview: in its recipients section, `__line_preorder_label` once opened into elements). The editor's default layouts of the order form, express order, cart, order page and product page place it on a new page.

## Which mails say it?
- The order receipt, as HTML and as plain text, to the customer and to the store. Payment, shipment and cart recovery e-mails do not name it.
- A design's own receipt e-mail: while its layout does not bind `__item_preorder_label`, the block above the order says "Product: Pre-order, ships from …" (`pg_order_view_told_preorders()`, #23093); no design template binds it. Not for a cancelled order.

Tests: `tests/preorder_classic_pages_test.php`.
