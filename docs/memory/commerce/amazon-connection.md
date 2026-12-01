---
name: amazon-connection
description: Amazon marketplace accounts: the amazon connect provider connected from a pasted refresh token, one connection a region, the seller id and the marketplace remote select, the connector test
module: amazon
---

## How does a site connect Amazon?
- A private application of the seller's own company (architect 2026-11-28): registered in Seller Central's Developer Central and authorized there by the seller; no consent page, no return address. Connections › Amazon (the drawer of the Connections list) takes the LWA client identifier as Client ID and the client secret, then the seller pastes the refresh token (`Atzr|…`) in the Refresh token field and presses Connect a Amazon account.
- Provider `includes/connect/providers/amazon.php`, built by `pg_amazon_provider()` in `includes/fn/amazon.php`; purpose `amazon` (no scopes: SP-API grants by the application's roles). Token endpoint `api.amazon.com/auth/o2/token`, secret in the body; access token one hour.
- The token is tried at once (`pg_connect_paste()`, `api/api-connected-accounts-pasted.md`); `pg_amazon_paste_identity()` asks `GET /sellers/v1/marketplaceParticipations` on NA, EU, FE in turn and names the connection by the first that answers: external id `region:eu`, label "Amazon · Europe". One connection a region; a token pasted again for the region replaces the kept one. A 5xx or no answer stops at once.
- SP-API takes the token in `x-amz-access-token`, no AWS signing; an expired token is refused with 403 and "expired" in the message or, as usual, in `details` beside "Access to requested resource is denied." (`pg_amazon_token_expired()`, `details` read since #12695), so `mp_amazon_api_call()` renews once with `pg_connect_access_token(..., true)`.

## What does a marketplace account hold?
- `mp_providers()['amazon']`: `seller_id` (text, Seller Central's Merchant Token, `pg_amazon_seller_id_valid()`: capitals and digits, 8 to 20) and `marketplace`, a remote select. One account a marketplace, a country (as eBay's sites); no table, no column.
- `pg_amazon_marketplaces()`: 23 marketplace ids with country, domain, currency and region (Turkey `A33AVAJ2PDY3EV` is in EU). The region gives the endpoint (`pg_amazon_endpoint()`) and the connection (`mp_amazon_connections()`: region => newest connection).

## What does the connector's test do?
- `mp_amazon_test_credentials($account, $call = null, $regions = null)` (`connectors/amazon.php`): no connection says "Connect an Amazon account on Connections first."; a seller id of the wrong shape asks Amazon nothing and names where the Merchant Token is.
- Reads the participations of every connected region; choices are the marketplaces with `isParticipating` that this version knows, "amazon.com.tr · TRY". One region answering is enough; none answering gives the first error.
- With a marketplace chosen it reads `GET /listings/2021-08-01/items/{sellerId}?marketplaceIds=…&pageSize=1`: a refusal there says the seller id is not the token's.
- Errors read SP-API's `errors[0].message` or LWA's `error_description` (`pg_amazon_error_text()`); 0, 429, 5xx are retryable.

## Where is it named?
- `pg_connections_registry()['amazon']` (marketplaces, place `marketplace_settings.php`) covers the marketplace, connect provider and purpose; privacy inventory US with order data. The setup lines name the private developer registration, the roles, the 180-day secret rotation and the 30-day data rule.
- Built in AZ1 of `plans/sales-channels-global.md`. Tests: `tests/amazon_test.php`, fixtures `tests/fixtures/amazon/` from Amazon's documentation.

## What is not verified?
- Nothing was tried against Amazon. Whether a refresh token of a unified account answers in more than one region, and whether searchListingsItems refuses a wrong seller id with 403 or 400, shows on the owner's first try.
