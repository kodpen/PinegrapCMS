---
name: carrier-origin
description: What USPS, UPS and FedEx must know about where a parcel is sent from before they are asked; what owner and buyer see when it is missing; countries without postal codes
module: carrier_api
---

## When is a carrier asked?
- Only with an origin: `pg_carrier_origin_ask()` stands before every rate and delivery date request in `shipping.php`; no token is fetched without one either (#19466, PR #20064).
- The origin is the organization's address (Site Settings > General > Organization). A stock location has a name and one free text, a shipping method no origin, so neither is read. A label service (Shippo, Sendcloud) keeps its own sender address and is not concerned.

## Which part does each carrier need? (`pg_carrier_origin_missing()`)
- All: an address somebody typed (`pg_organization_address_given()`); a sample with the sample's own 99999 is none, a postal code typed over it is.
- USPS and UPS: the ZIP code, whatever the country. Their requests here name the United States at both ends, and `pg_ups_services()` knows the US service codes alone.
- FedEx: the postal code where the organization's country uses them (`countries.zip_code_required`; the United States always), else the city. The request names the organization's country (`pg_carrier_origin_country()`: a code or a name; one that names no country is US). FedEx gives dates here, no money.
- Source: UPS's published Rating.yaml, "City: Required if country or territory does not utilize postal codes". FedEx's rule for the shipper of a rate was not found in writing; its Postal Code and Address Validation pages ask for the city or the postal code.

## What do people see?
- Buyer: what a carrier that gives no rate leaves: the method is not in the list, the others stay; the delivery date is counted from the method's transit days.
- Owner: a warning with a link to the address on the Shipping card of Site Settings > Ecommerce and on the carrier's page of Connections, while the carrier is connected (`pg_carrier_origin_notice()`).
- Site Log: one line a carrier, not one a checkout. `data/temp/carrier_origin.json` keeps what was told; the line comes again after the address was given in between, or when another part is missing.

## What of a shop outside the United States?
- UPS's and USPS's built-in rates stay for parcels sent from the United States; what such a shop reads and uses, and a rate in another currency: [[carrier-rates-united-states]].

Tests: `tests/carrier_origin_test.php`.

Related: docs/memory/commerce/seller-address-typed.md, docs/memory/commerce/carrier-api-rates-and-tokens.md
