---
name: item-word-product-or-list
description: lang('Item') is a product in carts, orders, receipts and invoices; a list entry reads "Item (of a list)", a design's li layer "List Item"; Plate, Complete, Body, Browse
---

## What does lang('Item') mean?
- A product: the column of a cart, checkout, order, receipt, packing slip, invoice print and distance sales contract, and the order parts of the designer. The packs say "Ürün", "Artikel", "Artículo", "Article", neutral enough for a service, a ticket or a room.
- Symptom it fixed: shoppers read "Öğe", "Element", "Elemento", "Élément", a thing in a list, over the products of every order; the cart link in a page's header said "3 Öğe" (`Item{suffix:1}`).
- `Items` is products too: "Ürünler" in Turkish. It read "Ürün Adedi", a count, over the product list of the classic product page.
- The key stayed and the wording changed, so the sixty places were left alone and a text an operator set on the Translations screen is kept.

## What does an entry of another list read?
- `(lang(array('string' => 'Item (of a list)', 'if_known' => true)) ?? lang('Item'))`: the import's notes, the visitor report's content tables, the accountant file's Summary sheet, the value `item` of a flow's For each box, the Workspace's note tables and checklist table. `Items (of a list)` names what a list column of a Data table holds.
- English has no wording for the bracket key, so the screen keeps "Item". A new key of this kind is added to tr, de, es and fr together.
- A `li` layer of a design template or a palette block is `List Item`, its `ul` `List`; the PHP template and its JavaScript twin keep one name. A saved page keeps the layer names it was made with.

## Which other words were split?
- `Plate (of a vehicle)` on ERP waybills: Plaka, Kennzeichen, Matrícula, Immatriculation. `Plate` alone is the architecture template's drawing plate: Levha, Tafel, Lámina, Planche.
- `Complete` / `Incomplete` are states, and the form import reads them back; the buttons on a submitted form's page read `Submit` and `Convert Incomplete`.
- A walk-in's number is `Queue number` (the API's "not found", the flow's value); `Number` is a kind of value ("Sayı").

## Which wordings changed alone?
- `Article` is a written text, "Yazı" in Turkish, asked only by the bike shop's News form (`blog_new`); it read "Ürün" over the post's text (#22337). A site that imported the template before keeps the stored label (`form_fields.label`).
- `Body` is "Textkörper" in German: an e-mail's text, a table's body and a request's body. `Browse` is "Göz at" in Turkish, a button and a way to show a group; "Tarama" is scanning.

- Held by `tests/item_word_product_test.php`. Related: [[panel-shared-keys]], [[lang-pack-translating]].
