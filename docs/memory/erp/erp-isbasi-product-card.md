---
name: erp-isbasi-product-card
description: How İşbaşı keeps a product card per item code and reads the withholding from it; a product's code there is PG-<id>, never the SKU or its image block; the one-time "new card" note on the invoice
---

## What does İşbaşı do with a line's item code?
- `productDetail.itemCode` names a product card. The first line with a new code opens the card with that line's `productDetail` (name, unit, VAT, withholding); later lines with the same code use the card. A line of an event's date gives the card the product's name without the date (erp-order-line-event-date.md).
- An empty item code opens a new card with a random code on every line (seen in the test environment); not changed yet.

## Which code does a product go with?
- `PG-<product id>` for every product (`erp_edoc_product_code()` in `edoc/registry.php`, for any driver that needs a code of its own): unique, short, and the same after the SKU is renamed. A renamed SKU would open a second card and split the stock there.
- The SKU (`products.name`) goes in the line's `description`, left out when the line's name already holds it (`erp_line_product_codes()`, `erp_line_code_shown()`: erp-line-product-code.md).
- Symptom before: the code was read from `products.code`, which is the product's image block (HTML, commerce/orders-table-columns.md). A product with a block went out under the first 50 characters of its HTML, and products whose blocks begin alike shared one card, its withholding too.

## What does the invoice screen say about the new card?
- A product that went out under its HTML gets a new card with its next invoice; its stock at İşbaşı stands on the old one. The e-Document card says so before such an invoice is sent (`erp_edoc_isbasi_send_note()`), naming the products.
- Once: the `config_text` row `isbasi_own_codes_since` keeps the time of the first send with the new codes. A product is named while an earlier İşbaşı send holds it (with the line's withholding) and none since. An image block written or deleted after the old send is not known, so the note goes by today's block.

## Where does İşbaşı read the withholding from?
- From the product card, not the line: a code first seen without withholding keeps none, and a later withholding line with that code goes out without it; a card opened by a withholding line puts it on every later line with the code. The card is never updated through the integration (test environment, 2026-11-17).
- The VAT rate and the exemption code are read from the line, so they need no such care.

## How does the driver keep the withholding right? (`erp_edoc_isbasi_item_code()`)
- A withholding line's item code ends in `-T<code>-<rate>`: product 12 with 624 at 20 → `PG-12-T624-20`; a line without a product → `PG-T624-20`. Each withholding has its own card, so the card's withholding is always the line's.
- A line sent as one piece (a price finer than a hundredth, `erp-fine-unit-price-services.md`) adds `-SUM`: `PG-12-SUM`, `PG-12-SUM-T624-20`.
- Other lines without withholding keep `PG-<product id>`, and a line without a product keeps an empty code.
- Before this, a product sold once without withholding and then with it went out without the withholding while the ERP counted it: the e-document and the ERP disagreed on the total.

Related: docs/memory/erp/erp-isbasi-invoice-payload.md, docs/memory/erp/erp-parasut-product-card.md
