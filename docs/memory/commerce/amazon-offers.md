---
name: amazon-offers
description: Amazon offers on catalogue products: the barcode searched in the catalogue (GTIN-14 match), LISTING_OFFER_ONLY validated in preview then sent, refusals per item, the ASIN or the issues read back
module: amazon
---

## How does an article reach Amazon?
- `mp_amazon_create_listings()` (`connectors/amazon.php`, entry `create_listings`) puts an offer on a product Amazon's catalogue already has. A product the catalogue lacks is created as a new product (`amazon-new-products.md`).
- Each product is its own listing, SKU = the product's code (`products.name`, at most 40). Calls: `GET /catalog/2022-04-01/items` (searchCatalogItems, 20 barcodes a call, one identifier type a call, includedData identifiers, productTypes, summaries, every page by its `nextToken`, ten at most, since #12695); then a product's `PUT /listings/2021-08-01/items/{seller}/{sku}` with `mode=VALIDATION_PREVIEW`, and only when the preview passes the same body without it.

## How is the barcode matched?
- `pg_amazon_identifier()`: the product's first barcode, spaces and dashes taken out, must be 8, 12, 13 or 14 digits with a correct check digit (`pg_amazon_gtin_valid()`). 12 digits search as UPC, 14 as GTIN, the others as EAN (JAN on amazon.co.jp).
- `pg_amazon_catalog_matches()` keys the catalogue's identifiers of the account's marketplace by GTIN-14 (`pg_amazon_gtin14()`), so a UPC matches the EAN-13 with a leading zero. One ASIN found is offered; several are refused naming them, never guessed.

## What is in the offer? (`pg_amazon_offer_body()`)
- `requirements` LISTING_OFFER_ONLY; `productType` the catalogue product's type in the marketplace, else the article's paired type.
- Attributes: `condition_type` new_new, `merchant_suggested_asin`, `purchasable_offer` with the marketplace's currency and `our_price[0].schedule[0].value_with_tax`, `fulfillment_availability` channel DEFAULT with the article's quantity (never below 0).
- Price: `pg_amazon_offer_price()`, the checkout's tax-inclusive price in hundredths times `mp_amazon_rate()`, rounded half away from zero; whole yen for JPY. The rate is `1 / pg_currency_rate()` of today (`pg_amazon_market_rate()`): the table holds base units per unit of the currency. Before #12695 it was used unturned: prices about 38 times too high from a TRY shop on amazon.de (eBay, Etsy: #12687).

## What is refused, and where does it show?
- The whole article, before any call (the article's row): no marketplace, a seller id of the wrong shape, no rate, an item with no price, or no item with a barcode Amazon can be searched by (the first reason given).
- One item (its mapping, by the verdict in `data['results']`): no barcode, a barcode that is no GTIN, a SKU over 40, several catalogue matches, a preview or submission whose `status` is not VALID/ACCEPTED or that carries an ERROR issue (`pg_amazon_submission_verdict()`, up to three messages). A WARNING never refuses. A refused preview sends nothing.
- No answer, 429 or 5xx on any call gives the whole article back to the queue; every call reads or replaces.
- The base's mandatory check still asks the paired type's required attributes on the Listings view before an offer goes, though an offer does not send them.

## How are state and issues read back?
- `mp_amazon_listing_status()` (entry `listing_status`): `GET /listings/2021-08-01/items/{seller}/{sku}?includedData=summaries,issues` a SKU. `pg_amazon_listing_state()`: an ERROR issue is `rejected` with its messages; a summary on the marketplace with an ASIN is `approved` and the ASIN becomes the mapping's `remote_id`; else `pending`; 404 `unknown`.
- The create verdict carries no `content_id`, so the job's listing state pass reads the ASIN once Amazon has processed the submission.

## What is not verified?
- Built in AZ3 from Amazon's documentation; fixtures `catalog-search.json`, `listing-*.json`; tests `tests/amazon_listings_test.php`. A 429 on a listing call retries the article. Whether a 400 of putListingsItem carries `issues`, and whether amazon.co.jp needs JAN rather than EAN, show on the owner's first try.
