---
name: spare-parts-shop-hunt
description: Bug hunt of a shop that sells spare parts (2026-12-24): codes with dashes, slashes and blanks in the searches, parts and machines, a replaced part; what was fixed, read clean, left
---

## What did a customer meet, and what was fixed?
- A part "AB-1200/3" was found by that exact spelling only. "AB1200/3", "ab1200 3" and "AB12003" now find it in the shop, the site search, the Products list, Ctrl+K and the product picker: `data/product-code-spelling-search.md`.

## What was walked and read clean?
- On a sandbox with the Store template and 66 parts: codes with I, İ, ı and i and in small letters; the filter by model with paging; sorting by name; the shop's box finding a product by its attribute option.
- A replaced part: off sale its address answers 404 with the link to the shop and it leaves the search; a short link of the type URL on the old product address answers 301 to the new part, query kept; the old code in the new part's Search Keywords finds the new part.
- An order of three parts by bank transfer: the order page, View Order and the printed order show code and name of each.

## How is "fits these machines" kept?
- A product holds one option of an attribute (Edit Product, on purpose), so a part that fits several models is put into one product group for each model. A second way waits for a decision (#19415).

## What was left?
- #19411 Create Order, the ERP product lookup and the products API still want the code as it is stored.
- #19412 MPN, GTIN and barcode are searched nowhere; the site search does not know attribute options.
- #19414 Create Short Link does not offer a designed site's product page.
- Waiting for a decision: words in another order (#19413), an order typed as a list of codes (#19418).

- The code on the ERP papers and on the Store template's product page came with PR #19599: `erp/erp-line-product-code.md`, `designer/design-template-starter-add.md`.

## What was not tried?
- The import file and the barcode screens with such codes, parts by the metre or in packs, a drawing with numbered parts, a question on the product page, the wrong part sent back, picking list and parcel label, ordering a past order again.

Related: docs/memory/data/product-code-spelling-search.md, docs/memory/commerce/product-off-sale-hunt.md, docs/memory/platform/short-link-redirects.md
