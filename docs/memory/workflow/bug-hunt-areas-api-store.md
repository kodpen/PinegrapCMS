---
name: bug-hunt-areas-api-store
description: Bug hunt of the external API store reference data (includes/api/resources/store.php, PR #13613): four faults fixed, what read clean
---

## What was the area?
- `includes/api/resources/store.php`: shipping methods and their zones, tax zones, countries and states, the currencies a visitor can see prices in, product feeds, the zone and shipping method writes, and their tests.
- Not touched: `store_lookups.php`, `offers_create.php`, `campaign_profiles.php` (held by other PRs).

## What did PR #13613 fix?
- A pickup shipping method (a stock location set on the screen) took rates, a live rate and address limits through the API, so checkout charged a pickup or hid it by the address; the read did not say it was a pickup. Now the screen's pickup columns are laid over the write and the read carries `pickup_location_id` (`commerce/stock-locations-pickup.md`).
- `GET /store/currencies` called every currency one visitors see prices in, also one hidden with a 0 rate: a client showed prices as 0. Now `offered` says so (`commerce/visitor-currency-zero-rate.md`).
- The zone and tax zone writes took only 2–3 letter country codes, while a country's code is any text up to 50 characters: a stored country (GB-SCT) could not be put in a zone (`api_store_zone_country_code_clean()`).
- `base_rates` tiers above the unsigned column were cut in silence, and two tiers from one `from_subtotal` kept only the last: both are 422 now, at the 2147483647 ceiling of the other money fields.

## What was read and found clean?
- The base rate tiers against `get_shipping_method_base_rate()`, the time window and cut-off reads, the day sets, the partial update of every field, the label link and live rate rule, zone ids and excluded dates, dry run before every write.
- The zone and tax zone reads (countries, states with their country), the tax rate bounds, the feed states against `pg_product_feed_health()`, the currency symbol as text.
- Left as they are: `carrier_tax_number` is refused above 11 characters before the screen's cleaning (the column is 11 wide); `available_until` sent as a bare day is that day's midnight, as for every datetime write.

Related: docs/memory/workflow/bug-hunt.md
