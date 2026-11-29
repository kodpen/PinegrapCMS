---
name: amazon-product-types
description: Amazon product types as Listings view categories: a marketplace's whole list under amazon:<marketplace id>, required attributes from the JSON Schema, shapes kept, fields the listing fills
module: amazon
---

## Where do an Amazon account's categories come from?
- Amazon has no category tree: its product types (SHIRT, LUGGAGE) are the categories. `mp_amazon_category_tree()` (`connectors/amazon.php`) asks `GET /definitions/2020-09-01/productTypes?marketplaceIds=<marketplace>` with no keywords, which answers every type of the marketplace, display names in its language (kept up to 16 MB, timeout 60 s).
- `pg_amazon_product_type_rows()` (`includes/fn/amazon.php`) makes each a leaf with no parent: `remote_id` the type's name, `name` its display name, `path` "Gepäck (LUGGAGE)", so the Listings view's search by words finds a type by either. A name that is not `[A-Z0-9_]{1,64}` is left out. An empty list is an error, never an empty cache.
- Amazon's keyword search of types was not used: the whole list is one call and the Listings view searches the cache like every marketplace's (`marketplace-listing-view.md`).
- No marketplace chosen: "Choose the account's marketplace and save it first.", nothing asked.

## Under which key are they cached?
- `mp_amazon_category_key()` = `pg_amazon_category_key()`: `amazon:<marketplace id>`, at most 21 characters of the column's 30; types and attributes change by country. No marketplace gives '' (the provider's key). No table, no column.

## How are a type's attributes read?
- `mp_amazon_category_attributes()` asks `GET /definitions/2020-09-01/productTypes/{type}?marketplaceIds=…&requirements=LISTING&requirementsEnforced=ENFORCED&locale=DEFAULT`; its `schema.link.resource` (https only, `pg_amazon_schema_url()`) is a signed download fetched with no token (`mp_amazon_schema_fetch()`, up to 32 MB, 60 s). A failed download is retryable.
- A type name that is not a product type's is never sent.

## Which attributes become rows?
- `pg_amazon_attribute_rows()`: only the schema's top-level `required`, in its order, all `mandatory`, `is_variant` 0. Conditional requirements (`allOf`/`if`) are not read.
- Left out, filled by the listing from the shop's data (`pg_amazon_filled_attributes()`): item_name, externally_assigned_product_identifier, merchant_suggested_asin, supplier_declared_has_product_identifier_exemption, purchasable_offer, list_price, fulfillment_availability, condition_type, product_description, main and other image locators, skip_offer, parentage_level, child_parent_sku_relationship, variation_theme.
- An offer fills condition_type, merchant_suggested_asin, purchasable_offer and fulfillment_availability (`amazon-offers.md`); AZ4 fills the rest or changes this list.
- Kept shapes: items whose parts are `value` plus `marketplace_id`/`language_tag` only, the value text, number or boolean (`pg_amazon_value_shape()`). An enum is a closed choice (`enumNames` as the text, else the value); an `anyOf` with a free text branch keeps the suggestions open (`custom_allowed`); a boolean is Yes/No with ids `true`/`false`; a number is a text box.
- Another shape (a value with its unit, several parts) is left out of the cache: AZ4 names it in the listing's error from the schema.
- A type whose required attributes are all filled or of another shape caches no row and stays "unread" on the Listings view (the base re-reads a category with no cached rows).

## How is a product group paired?
- On Marketplace Products › Listings of the Amazon account, the same view, category search and attribute dialog as the others: it appears because the connector can `category_tree`.

## What is not verified?
- Built in AZ2 of `plans/sales-channels-global.md` from Amazon's documentation; fixtures `tests/fixtures/amazon/product-types.json`, `product-type-definition.json`, `product-type-schema.json`; tests in `tests/amazon_test.php`. Whether the list without keywords holds every type, and the schema's size for a large type, show on the owner's first try.
