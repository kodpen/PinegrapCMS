---
name: carrier-api-rates-and-tokens
description: UPS, FedEx and USPS REST calls (carrier_api.php): package sides sorted longest first, the access token cache and how a 401 is retried without a second fetch
module: carrier_api
---

## Which side of a package is its length?
- The longest. `pg_carrier_api_package_dimensions()` (pure) sorts length >= width >= height before `pg_ups_rate_request()`, `pg_usps_rate_request()` and `pg_usps_machinable()` read them.
- Why: a product's sides are typed in any order, while USPS's machinable limits (6-34 x 3-17 x 0.25-17 in) and every carrier's girth read the length as the longest side. A 4 x 10 x 2 in box was priced as non-machinable Ground Advantage, the dearer price (bug hunt carrier-api, 2026-11-29).
- The rate cache key (`get_rate_key()` in shipping.php) still uses the sides as typed; that only splits the cache, it never prices wrong.

## How is the access token kept?
- Among the service tokens (`pg_connect_service_get()`), with a fingerprint of environment, client ID and secret; a cached token is offered until two minutes before it expires (`pg_carrier_api_cached_token()`).
- A fetch runs under the MySQL lock `pinegrap_carrier_token_<carrier>`, and the cache is read again once the lock is held, because the carrier may revoke a token when a second one is fetched.

## What happens when the API answers 401?
- `pg_carrier_api_call()` fetches once more with `$force` and passes the refused token. Under the lock, a cached token other than the refused one is taken instead of fetching again, so two checkouts refused at the same moment fetch one new token, not two (bug hunt carrier-api, 2026-11-29).
- "Save and try" on the carrier's page and "Save and test the connection" on the Shipping card force a fetch with no refused token: they always ask the carrier.

## What happens when the carrier does not answer?
- The first call without an answer, or without a token, ends the carrier for that request: `pg_carrier_api_down()` keeps the reason and `pg_carrier_api_call()` gives it back without calling. A refusal (4xx, 5xx) is about its own request and stops nothing.
- Why (#18279): `shipping.php` asks for every shipping method and recipient in turn, and each waited 10 seconds for the same closed carrier.
- Test: `tests/carrier_api_down_test.php`.

Related: docs/memory/ui/connections-shipping-services-page.md, docs/memory/commerce/carrier-origin.md
Tests: `tests/carrier_api_test.php`.
