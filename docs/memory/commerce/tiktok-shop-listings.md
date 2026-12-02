---
name: tiktok-shop-listings
description: TikTok Shop listings: refusals before any call, pictures as files, one product with a SKU a product, price in the shop's currency, weight in kg, audit read back as listing status
module: tiktok_shop
---

## Which calls list an article on TikTok Shop?
- `mp_tiktok_shop_create_listings()` (`connectors/tiktok_shop.php`, entry `create_listings`): `POST /product/202502/products/search` with the article's codes as `seller_skus`; each picture `POST /product/202309/images/upload` (multipart, `data` + `use_case=MAIN_IMAGE`, no shop_cipher; the body is left out of the signature, as TikTok signs a form); then `POST /product/202309/products`, or `PUT /product/202309/products/{id}` when the search found a product with one of the codes (its SKU ids kept).
- Nothing is stored: the search stops a second send making a second product.

## What is in the body? (pure, `includes/fn/tiktok_shop.php`)
- `pg_tiktok_shop_product_body()`: `save_mode=LISTING`, title (a single product's own, else the group's), the first product's HTML description (the title in a paragraph when empty), the paired leaf and `category_version` (`tiktok-shop-categories.md`), up to 9 picture uris, `package_weight` in KILOGRAM, product attributes from the first product.
- A SKU a product: `seller_sku` = the product's code, `inventory` at the account's warehouse (held to 0..99,999), `price` {amount, currency}. `sales_attributes` (the category's SALES_PROPERTY ones, read from the attribute cache) only for two or more SKUs; a value from TikTok's list by `value_id`, else `value_name`.
- No brand is sent (`brand_id` is optional); a brand id would be a stored value, asked of the architect first.

## How are price and weight worked out?
- `pg_tiktok_shop_price()`: base price through its minor unit, times `1 / pg_currency_rate()` of today (`pg_tiktok_shop_market_rate()`, rate direction as #12712), `round()`ed; JPY, IDR and VND without decimals. The currency is the shop's market's (`pg_tiktok_shop_markets()`).
- `pg_tiktok_shop_weight_kg()`: `products.weight` is pounds; sent in kg to three places, at least 0.001. `mp_listing_items()` now carries `weight` for every provider.

## What is refused before any call?
- No shop or warehouse chosen; no paired category; a product without picture or weight; a code TikTok refuses (EU: 6-70 of letters, digits, space and `. - _ @ # & * + / ( )`; elsewhere 1-50 without space); a title outside 1-255 (BR, MX 1-300; SEA 25-255); a description over 10,000; two or more products without the same 1-3 sales attributes; a picture not JPEG, PNG or WebP or over 10 MB; no rate; no price.

## How are verdicts and the audit read?
- An accepted call is every SKU's ok, no listing id: the mapping waits with `remote_id` '' and the listing read (`mp_sync_listing_states()`) asks `listing_status`. A refusal is every SKU's verdict with TikTok's code and message; no answer, 429, 5xx or TikTok's retry codes give the article back to the queue.
- `mp_tiktok_shop_listing_status()`: Search Products (`tiktok-shop-search-products.md`); `pg_tiktok_shop_listing_state()`: ACTIVATE approved with the product id as `remote_id`; SELLER_DEACTIVATED approved and noted locked; FAILED, PLATFORM_DEACTIVATED, FREEZE rejected with up to three `audit_failed_reasons` from one Get Product a product; DRAFT, PENDING, SCHEDULED pending; DELETED or not found unknown.

## What is not verified?
- Built in TT3 of `plans/sales-channels-global-steps.md` from Create Product, Edit Product, Upload Product Image, Search Products (202502) and Get Product (December 2026); fixtures `tests/fixtures/tiktok_shop/product-*.json`, `products-search*.json`, `image-upload.json`, `error-product-weight.json`; tests `tests/tiktok_shop_listings_test.php`.
- Open: a SKU with 0 stock (TikTok's range starts at 1 on create); whether an edit without a SKU's id makes a new SKU; whether an approved product's later edit refused by the audit should be read again (an approved row is not asked about again; TikTok keeps the old version live). The first try is the owner's.
