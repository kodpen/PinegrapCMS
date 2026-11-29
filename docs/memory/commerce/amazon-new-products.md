---
name: amazon-new-products
description: Amazon products the catalogue lacks, created under the paired type with the shop's data, site picture URLs and paired attributes; other shapes named in the error
module: amazon
---

## When is a new product created?
- `mp_amazon_create_listings()` searches the catalogue by the article's barcodes (`amazon-offers.md`). An item whose barcode the catalogue lacks goes to `mp_amazon_new_product_body()` (`connectors/amazon.php`) and is sent with `requirements` LISTING under the article's paired product type, previewed first like an offer (`mp_amazon_listing_put()`). Several matches are still refused, never guessed.
- An item with no barcode is still refused: Amazon creates a product without one only for a brand with a GTIN exemption from Seller Central, which is not built.

## Where do the schema and the language come from?
- `mp_amazon_type_schema()`: the definition call and the schema download of `amazon-product-types.md`, read once a type per call; the definition's `locale` (locale=DEFAULT, e.g. de_DE) is the language tag of text attributes. `mp_amazon_category_attributes()` uses the same function.
- A schema download that fails gives the whole article back to the queue; a definition refused (not 429/5xx) is the item's error.

## What is in the body? (`pg_amazon_product_body()`)
- `item_name` the item's title (200), `externally_assigned_product_identifier` type ean/upc/gtin/jan with the barcode, `product_description` the description as plain text (`pg_amazon_plain_text()`, 2,000), `main_product_image_locator` and `other_product_image_locator_1..8` with `media_location` the site's own picture URLs (`mp_listing_images()`), and the offer's condition, price and quantity (`pg_amazon_offer_attributes()`, shared with the offer body).
- The attributes paired on the Listings view, each `[{value, marketplace_id, language_tag?}]` (`pg_amazon_attribute_entry()`): a choice by its id, a number sent as a number, a yes/no as a boolean, `language_tag` only where the schema's items carry one. A paired value never overrides the filled ones (`pg_amazon_new_product_filled()`).

## Which required attribute is named in the error?
- `pg_amazon_unheld_required()`: a top-level required attribute neither filled by the new product nor of a shape the pairing screen holds (a size with its unit, several parts), or absent from the schema's properties; by its title. Any one refuses the item before a call: "… its product type LUGGAGE requires Verpackungsabmessungen, which the Listings view cannot fill in. Create the product in Seller Central."
- Attributes the shop's data stands in for but a new product does not send (list_price, skip_offer, parentage, the exemption) are left to Amazon's preview, whose issues are the item's error. Conditional requirements (`allOf`/`if`) are not read.

## What is not verified?
- Built in AZ4 of `plans/sales-channels-global.md` from Amazon's documentation with the AZ2 and AZ3 fixtures; tests in `tests/amazon_listings_test.php`. Whether Amazon accepts the site's picture URLs as they are (http, size), and the identifier type names per marketplace, show on the owner's first try.
