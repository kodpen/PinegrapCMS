---
name: bug-hunt-areas-carrier-api
description: The third carrier API bug hunt (2026-12-08): UPS, FedEx and USPS tokens and requests in carrier_api.php; one fault fixed (the UPS shipper ZIP+4), what read clean and what was left
module: carrier_api
---

## Which area was hunted?
- `includes/fn/carrier_api.php`: the tokens and requests of UPS, FedEx and USPS, with their callers in `shipping.php` read only for what the functions are given.
- The hunts before it: #12527 (`commerce/carrier-api-rates-and-tokens.md`, two faults) and #12700 (`bug-hunt-areas-shipping-carriers.md`, read clean).

## What fault was fixed?
- The UPS rate request sent the store's ZIP code as typed. UPS's Rating API takes at most nine characters for the shipper's postal code (`Shipper_Address.PostalCode`, maxLength 9 in UPS's published Rating.yaml), so a store whose site settings hold a ZIP+4 ("30301-1234", ten characters) got no UPS rate at checkout.
- Fix: `pg_ups_rate_request()` now sends the five digits (`pg_usps_zip()`), which rate the same; the recipient's ZIP was already cut to five in `shipping.php`. Test: `test_ups_rate_request_shipper_zip_plus_four_is_cut_to_five_digits`.

## What read clean?
- Token request (Basic for UPS, form for FedEx and USPS), token parse, fingerprint, cache and lock, the 401 retry with the refused token, HTTP and headers, error text of all four answer shapes.
- Keys decide, choice refusal, forget, save, settings fields and save.
- UPS rate parse, FedEx request and delivery parse, USPS rate fit and parse, delivery path and parse, address path and parse.

## What was seen and left?
- A package with zero weight reaches UPS as `"0"` and USPS as `0`. Neither published spec states a minimum (USPS prices_3.yaml has none; UPS gives only maxLength 6), so it was not changed without a refusal seen.
- A product without dimensions counts as non-machinable in `pg_usps_machinable()`, so a non-machinable USPS price is preferred when the answer offers one. Left: whether a blank size should be priced as machinable is a behaviour choice.
- The FedEx shipper postal code is sent as typed; FedEx's limit was not checked.

Related: docs/memory/commerce/carrier-api-rates-and-tokens.md, docs/memory/workflow/bug-hunt-areas-shipping-carriers.md
