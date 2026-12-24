---
name: carrier-rates-united-states
description: The built-in UPS and USPS rates are for parcels sent from the United States, in US dollars: where the owner reads it, what a shop elsewhere uses instead, a rate in another currency than the shop's
module: carrier_api
---

## Whose rates are the built-in ones?
- UPS's and USPS's for parcels sent from the United States: `pg_ups_rate_request()` and `pg_usps_rate_request()` name it at both ends, and the service lists hold the US services alone. Architect (2026-12-24): they stay that; a shop elsewhere takes its rates, UPS's included, from a label service that quotes (Shippo, Sendcloud and the local ones, [[carrier-label-rate]]).
- FedEx gives this site dates and no money, so it has no currency question.

## Where does the owner read it?
- On the carrier's page of Connections and under Service on the shipping method's form (`pg_carrier_rate_place_html()`), only for UPS and USPS.
- A shop whose organization's country is another one (`pg_carrier_origin_country()`; an empty one counts as the United States) reads there in one line where its rates come from, with a link to the Shipping group of Connections. One in the United States with another currency reads that the methods are left out.

## What happens to a rate in another currency than the shop's?
- It is refused, never converted and never shown: `pg_carrier_currency_refused()` in `get_shipping_realtime_rate()` returns false, so the method is not offered, as without an origin ([[carrier-origin]]).
- Asked before the cache is read and before the carrier is called: both price in US dollars (USPS's answer names no currency), so a shop with another base currency waits for nobody and a rate cached before the currency changed is not charged. UPS's answer is looked at again: `pg_ups_rate_parse()` leaves out a charge whose `CurrencyCode` is another one.
- The label services differ on purpose: their quotes are converted at the shop's exchange rate ([[shipping-label-checkout-rate]]).
- Before, 23.10 US dollars was charged as 23.10 of the shop's currency.
- The Site Log says why once a carrier (`pg_carrier_tell_once()`, the file `carrier_origin.json` beside the missing origins), again after the currency was right in between.

Tests: `tests/carrier_origin_test.php`.

Related: docs/memory/commerce/carrier-label-rate.md, docs/memory/commerce/shipping-label-checkout-rate.md
