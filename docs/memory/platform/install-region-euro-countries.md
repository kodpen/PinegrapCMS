---
name: install-region-euro-countries
description: The region files of Germany, Spain and France (regions/de.php, es.php, fr.php): VAT rate and source, one home zone with Standard Shipping, Spain's provinces, places outside the country's VAT area
module: install_region
---

## What does a new site in Germany, Spain or France start with?
- The euro, the capital's time zone, one tax zone with the standard VAT rate, one shipping zone holding the whole country and one sample method, "Standard Shipping" (Standardversand, Envío estándar, Livraison standard): 5 euros, 3 transit days, the shipping days of `tr.php`'s sample. "Rates by the buyer's country" stays off.
- No other zone: a buyer abroad reads "We cannot ship to this address" until the shop makes a zone.
- Before, these sites had no shipping method and could not sell a product that is shipped (#19692; fixed in #19856).
- The shop has no "prices include tax" setting, so VAT is added to the price at the checkout; it is not charged on the shipping fee.

## Which rate, and from where?
- Read on 2026-12-24. Germany 19 %: zoll.de (customs, under the finance ministry), page "Zolltarifauskunft für Umsatzsteuerzwecke". Spain 21 %: Agencia Tributaria, page "Tipos impositivos IVA" (updated 2026-12-04). France 20 %: BOFiP BOI-TVA-LIQ-20, in force.
- `tests/install_region_euro_test.php` holds each equal to the newest row of the EU list (`commerce/tax-eu-standard-rate.md`), never to the day's: the PR that adds a row fails until it changes the file too, and no check turns red by the date alone. A running site keeps its own row.

## Which states are listed?
- Spain: the 50 provinces, Ceuta and Melilla from INE's list; the file keeps INE's number (the first two digits of the postal code) beside each. Germany and France: none, so their address asks for no state (`commerce/checkout-state-list.md`).
- The code written to `states` is the province's name, as in `tr.php`: an address prints the code, and "28013 Madrid, 28" is no address. INE's "Palmas, Las" is "Las Palmas". `plate_code` stays empty: its reader takes every filled row as a Turkish province.
- The United States' states come from `default.php`, as on every site.

## Which places of the country are outside its VAT area?
- Spain: the Canary Islands (Las Palmas, Santa Cruz de Tenerife), Ceuta and Melilla. The tax zone names the other 48 provinces, so an address there pays 0. With "Rates by the buyer's country" on they would take 21 %: the shop then needs a zone of 0 for them.
- France's overseas departments (GP, MQ, RE, GF, YT) are countries of their own in the list and are in neither zone: no order is shipped there until the shop adds a shipping zone, and a tax zone for GP, MQ and RE (8.5 %; GF and YT have no VAT).
- Germany: Büsingen and Heligoland are outside the VAT area but have no code of their own, and pay the German rate. No zone can tell them apart (a zone knows no postal code), and adding them as states would make every German buyer pick a state: the shop settles such an order by hand.
- The shipping zone holds the whole country, the islands at the same sample price: All Shipping Methods says it is a sample until the shop saves it (`ui/launch-journey-taxes-shipping.md`).

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-built.md, docs/memory/commerce/tax-eu-standard-rate.md, docs/memory/commerce/zone-whole-country.md
