---
name: product-ease-round
description: Ease round ER1 of the Product screen (Create/Edit Product, product_builder.php): what stopped the T-shirt job, the card order now, the barcode pointers, the field-name pin, what is left
---

## What was the job, and what stopped it?
- Job (ease round ER1, `panel-ease-round-rules.md`): add a T-shirt in three sizes with a price, a picture and stock, then find where its barcode goes. Used on a sandbox at 1440 and 390 px, light and dark, by keyboard, before the change (PR #15022).
- "Main Informations" was one card 2,018 px tall: name, SKU, price, the selection type and three quantities, two description editors, then the tax rate (1,548 px down), stock tracking, recurring payment, shipping with 13 open fields and commission. Variants started at 2,517 px, below the weights and dimensions.
- The barcode box sat at 4,000 px under "RSS Feed", a name that says nothing of barcodes. Once sizes were picked the box hid with no word on where it went (GTIN had a note, the barcode none). On Edit Product the barcode lives in the side column's panel, which has no title, and the card named after feeds never pointed there.

## How is the screen laid out now?
- Selling first: Performance (edit), "Name and price" (`pg_pb_sec_basic`: name, SKU, price, Enabled, Taxable and its rate, compare-at price, recurring payment), market prices (edit), Images, "Description" (`pg_pb_sec_description`).
- Options and stock: "Stock and order quantity" (`pg_pb_sec_stock`: stock tracking with quantity, message, backorder, preorder; then selection type and the three quantities), bundle, Variants, "Shipping" (`pg_pb_sec_shipping`, only while the store's Shipping is on), Checkout Options (commission joined it).
- Catalogue and search: Parent Product Groups, Site Search & SEO. Then "Feeds and barcode" (`pg_pb_sec_identifiers`, was "RSS Feed") and Google Merchant.
- After the sale (`pg_pb_sec_after_sale`, was "Advanced Settings"): Membership and access, Email Gift Card, Event Tickets, Order Complete Options, Submit Form, Add Comment, "Quantity for Submit Form and Add Comment" (`#pg_pb_submit_quantity`, ES6). Last, "Advanced" (`pg_pb_sec_advanced`): Product Form, Helpful Contents.
- "Description" holds Full Description open and Details folded (`pg_sub_fold()`, `#pg_pb_details_fold`, state "Empty"/"Filled"); the fold opens by itself when `pg_pb_rich_text_filled()` finds text, a picture, table or embed. The card went from 809 to 520 px at 1440 (ES6).
- The section rail (`$pg_pb_sections`) lists them in the same order. The ids `pg_pb_sec_basic` (the SKU check scrolls to it) and the field ids are unchanged.
- The Membership fold opens when membership days or private access are set; `send_to_page` stays stored while private access is off (`product-ease-second-round.md`).

## Where does the barcode go?
- Create, one product: the Barcode box in "Feeds and barcode". Create, with variants: the box hides and `#pg_pb_barcode_moved` says "Set for each variant, under its row in Variants" with a link to the Variants card (`product_builder.js` `setIdentifierScope()`); the GTIN note says the same.
- Edit: the card shows a "Barcode" line linking to the side panel `#pg-barcode-card` ("Set or print the barcode in the barcode panel"). The panel is titled "Barcode" (icon and name, as the Preview card; `role="region"`), the type list beside it; "Edit Template" is a link under the buttons (ES6).

## Where are the two quantity choices?
- `product-quantity-groups.md`.

## What keeps the posted form the same?
- `tests/product_builder_field_names_test.php` pins the 119 names the `pg_pb_render_*()` functions draw (`name="…"`, switch `'name' =>`, picker fields). A layout change keeps the set; a new field updates the list in the same PR.

## What is left?
- The guided tour opens on every first visit; it no longer takes Enter from a page field (#15119, `tour-keys.md`). The second round's ES6: `product-ease-second-round.md`.

Related: docs/memory/ui/panel-ease-round-rules.md, docs/memory/ui/edit-screen-wide-layout.md, docs/memory/ui/look-kept-screens.md
