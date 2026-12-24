---
name: carrier-rates-united-states
description: The built-in UPS and USPS rates are for parcels sent from the United States, in US dollars: where the owner reads it, what a shop elsewhere uses instead, a rate in another currency than the shop's
module: carrier_api
---

## Whose rates are the built-in ones?
- UPS's and USPS's for parcels sent from the United States: `pg_ups_rate_request()` and `pg_usps_rate_request()` name it at both ends, and the service lists hold the US services alone. Architect (2026-12-24): they stay that; a shop elsewhere takes its rates, UPS's included, from a label service that quotes (Shippo, Sendcloud and the local ones, [[carrier-label-rate]]).
- FedEx gives this site dates and no money, so it has no currency question.

## Where does the owner read it?
- On the carrier's page of Connections and beside Carrier Service on the shipping method's form. A shop whose organization's country is another one reads there in one line where its rates come from, with a link to the label services.

## What happens to a rate in another currency than the shop's?
- It is refused, never converted and never shown: the method is not offered, as without an origin (#19466), and the Site Log says why once.

Related: docs/memory/commerce/carrier-label-rate.md, docs/memory/commerce/shipping-label-checkout-rate.md
