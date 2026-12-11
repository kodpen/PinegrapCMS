---
name: tiktok-shop-connection
description: TikTok Shop marketplace accounts: the tiktok_shop connect provider (service ID, own authorize page and token address), the signed call, shop and warehouse selects
module: tiktok_shop
---

## How does a site connect TikTok Shop?
- Each site registers its own custom app in TikTok Shop's Partner Center (architect rule, as eBay and Etsy): Connections › TikTok Shop takes the app key as Client ID, the app secret as client secret and the Service ID as an option; connect.php is the app's redirect URL. Provider `includes/connect/providers/tiktok_shop.php`, built by `pg_tiktok_shop_provider()` in `includes/fn/tiktok_shop.php`; purpose `tiktok_shop`, which asks for no scope: TikTok grants what the app chose in Partner Center.
- The setup steps name Shop Authorized Information, Product Basic (every category, picture, product, stock and price call; without it each answers 105005), Order Information (Get Order List and Get Order Detail), Fulfillment Basic (Get Package Detail and Ship Package) and Logistics Basic. The order and fulfilment scopes were missing until #15027: the pull and the shipment report answered 105005.
- The authorize page is `services.tiktokshop.com/open/authorize?service_id=…&state=…` (`services.us.tiktokshop.com` when the option Partner Center is `US`), built by `pg_tiktok_shop_authorize_url()` through the provider's `authorize_builder`; no service ID, no page, and Connect says the app is not set up.
- The code is changed with a GET to `auth.tiktok-shops.com/api/v2/token/get` (app_key, app_secret, auth_code, `grant_type=authorized_code`, TikTok's own name); renewal `…/token/refresh`. The answer sits in `{code, message, data}` with an absolute `access_token_expire_in`; `pg_tiktok_shop_token_answer()` turns it into the standard names (`api/api-connected-accounts-own-endpoints.md`). Access token 7 days, refresh token as long as the authorization.
- A refusal comes back as `error=auth_denied`, shown like `access_denied`. The account is anonymous (`identity` false): one connection a site serves every shop of the authorization.

## How is a call signed?
- `pg_tiktok_shop_signed_url()`: host `open-api.tiktokglobalshop.com`, query app_key, timestamp and the call's own (shop_cipher …), then `sign` = HMAC-SHA256 hex with the app secret over secret + path + sorted query as name and value (sign and access_token left out) + JSON body + secret. The token goes in `x-tts-access-token`. Tested with TikTok's worked example (secret `e59af819cc`).
- `mp_tiktok_shop_api_call()` (connector) renews the token once on code 105002 or HTTP 401; ok only for code 0. Retryable: status 0, 429, 5xx, codes 36009002, 36009003, 36009007 (`pg_tiktok_shop_retry()`).

## What does a marketplace account hold?
- `mp_providers()['tiktok_shop']`: two remote selects, `shop` and `warehouse`. A shop value is `<region>:<cipher>` (`pg_tiktok_shop_shop_value()` / `_parts()`), so the region and cipher sit in the sealed credentials; its name "name · GB · GBP". Shops outside the 16 markets (`pg_tiktok_shop_markets()`, no Turkey) are left out.
- The test (`mp_tiktok_shop_test_credentials()`) reads Get Authorized Shops, then Get Warehouse List for the chosen shop or the only one; with several and none chosen it answers the shops alone, and the account's help says to choose, save and test again. Warehouses: enabled SALES_WAREHOUSE only, the default first, a shared name gets its city.

## Where is it named, and what is open?
- `pg_connections_registry()['tiktok_shop']` (group marketplaces, place `marketplace_settings.php`), privacy inventory SG with order data. Marketplace settings' search words name eBay, Etsy, Amazon and TikTok Shop.
- Categories and attributes: `tiktok-shop-categories.md`. Built in TT1 (`marketplace-tiktok.md`). Tests `tests/tiktok_shop_test.php`, fixtures `tests/fixtures/tiktok_shop/` from TikTok's pages. Nothing was tried against TikTok; the first try is the owner's.
- Open: which code a dead refresh token gets (it is kept as `last_error`, not marked to connect again); whether the US Partner Center app takes the same token host; SG as the privacy country is a guess for the rest of the world.
