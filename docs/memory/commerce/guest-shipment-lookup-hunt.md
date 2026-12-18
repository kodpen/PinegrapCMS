---
name: guest-shipment-lookup-hunt
description: Bug hunt of the guest parcel lookup (track_shipment.php): per-address 429 Retry-After fixed; matching, escaping, cache, CSRF, limits and template links read clean
module: shipment_lookup
---

## Which hunt read the guest parcel lookup?
- `[iş] Bug hunt — guest parcel lookup`: `track_shipment.php`, `includes/fn/shipment_lookup.php`, the `waf_rate` counter it uses, the page cache rule and the template footer links. Start file: `guest-shipment-lookup.md`; this file holds only the hunt.

## What did it fix?
- The per-address refusal (11th lookup in the hour) sent `Retry-After: 3600` whatever the time. The counter is a fixed window starting on the hour (`waf_rate_record()`), so a visitor refused at 10:59 could look up again at 11:00. Now `pg_shipment_lookup_retry_after()` sends the seconds left in the window. Test: `tests/shipment_lookup_hunt_test.php`.

## What was read and found clean?
- Matching: digits only for the number (no SQL from the field), e-mail compared lower-cased and trimmed on both sides with `hash_equals`; a cart (`incomplete`) never matches; another customer's order needs that customer's billing e-mail; an empty marketplace e-mail never matches.
- A cancelled order still shows its parcels (placed orders only is the rule); a deleted parcel row is gone from `shipping_tracking_numbers`, so it is not shown.
- Escaping: every printed value goes through `h()`; the carrier link is `http(s)` only (`pg_shipment_tracking_url_clean()`).
- Cache: `Cache-Control: private, no-store`; the page cache stores only router pages, and the POST does not dirty it.
- CSRF: the session token is checked before counting; an array field is dropped (`pg_request_single_values()`); an oversized body answers 413.
- Limits: the hourly window survives the rate sweep (retention at least an hour); `shipmail` is a long scope; the lookup POST is counted by the firewall's sensitive allowance like every POST.
- Texts: all `lang()` keys resolve in Turkish. Template links: Store, Boutique, Bookshop and Hello build the address like the panel link.

## What was left?
- The Events template's track badge reuses the `Track` key ("Takip Et") as its designer label (`pinegrap-events/parts.php`); design templates are paused, so it was not changed.

Related: docs/memory/commerce/guest-shipment-lookup.md, docs/memory/commerce/guest-shipment-lookup-limits.md, docs/memory/workflow/bug-hunt.md
