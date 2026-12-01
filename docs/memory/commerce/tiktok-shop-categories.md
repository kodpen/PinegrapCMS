---
name: tiktok-shop-categories
description: TikTok Shop categories and attributes on the Listings view: a shop's tree under tiktok:<region>, v2 or v1 by market, unusable leaves left out, sales attributes as variant rows
module: tiktok_shop
---

## Where do a TikTok Shop account's categories come from?
- `mp_tiktok_shop_category_tree()` (`connectors/tiktok_shop.php`) asks `GET /product/202309/categories` with the chosen shop's `shop_cipher` and `category_version` (timeout 120 s, kept up to 64 MB). No shop chosen: "Choose the account's TikTok shop and save it first.", nothing asked.
- `pg_tiktok_shop_category_version()`: `v2` (7-level tree) for US, EU and SEA shops, which TikTok says must pass it; `v1` (3-level, TikTok's default) for BR, MX and JP. A category id belongs to one tree; the attributes are asked with the same version.
- `pg_tiktok_shop_category_rows()` (`includes/fn/tiktok_shop.php`): TikTok answers a flat list; the path is made by walking `parent_id` up (a root's is `0`). A leaf whose `permission_statuses` is anything but `AVAILABLE` (INVITE_ONLY, NON_MAIN_CATEGORY, PROHIBITED) is left out, as is a node whose id is not a number or whose parent is missing. Nothing left is an error, never an empty cache.

## Under which key are they cached?
- `mp_tiktok_shop_category_key()` = `pg_tiktok_shop_category_key()`: `tiktok:<region>` (`tiktok:GB`), one tree a market; '' before a shop is chosen (the provider's key then, `ebay-categories.md` names the base). No table, no column.
- Two shops of one market share the cache, though TikTok's permission statuses are a shop's own: a leaf one shop may not use can be offered to the other and is refused when the product is created.

## How does an attribute become a row?
- `mp_tiktok_shop_category_attributes()` asks `GET /product/202309/categories/{id}/attributes` (timeout 60 s, 16 MB); an id that is not a number is never sent.
- `pg_tiktok_shop_attribute_rows()`: `id` is `attribute_id`, each value's `id` its value id. `mandatory` only for a PRODUCT_PROPERTY TikTok always requires (its field is spelt `is_requried`; `is_required` is read too). One required only on another attribute's value (`requirement_conditions`) is optional here.
- A SALES_PROPERTY (colour, size) is `is_variant`, answered by each product's own option (`marketplace-variant-attributes.md`). `custom_allowed` when `is_customizable` or no values: a text box offering the values.
- Not read: `is_multiple_selection` (one value is kept), `value_data_format`, `metric_standards`.

## How is a product group paired?
- On Marketplace Products › Listings of the TikTok Shop account, the same view, category search and attribute dialog as the other marketplaces: it appears because the connector can `category_tree`. Sending a product is TT3 of `plans/sales-channels-global-steps.md`.

## What is not verified?
- Built in TT2 from TikTok's Get Categories and Get Category Attributes pages (December 2026); fixtures `tests/fixtures/tiktok_shop/categories*.json`, `category-attributes.json`, `error-category-version.json`; tests in `tests/tiktok_shop_test.php`.
- Error 12052217 ("All region shops must use V2 categories") hints that BR, MX and JP may need v2 too; if the owner's first try shows it, `pg_tiktok_shop_category_version()` answers v2 for all.
