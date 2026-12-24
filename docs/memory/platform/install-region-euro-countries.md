---
name: install-region-euro-countries
description: The region files of Germany, Spain and France (regions/de.php, es.php, fr.php): VAT rate and source, one home zone with Standard Shipping, Spain's provinces, places outside the country's VAT area
module: install_region
---

## What does a new site in Germany, Spain or France start with?
- The euro, the capital's time zone, one tax zone with the country's standard VAT rate, one shipping zone holding the whole country and one sample method, "Standard Shipping". No other zone: an address abroad is told that no shipping method serves it, until the shop makes a zone.
- Before, these sites had no shipping method and could not sell a product that is shipped (#19692).

## Which places of the country are outside its VAT area?
- Spain: the Canary Islands, Ceuta and Melilla. The tax zone names the other 48 provinces, so an address there pays no mainland VAT.
- France's overseas departments (GP, MQ, RE, GF, YT) have country codes of their own and are in neither zone.
- Germany: Büsingen and Heligoland lie under the code DE and pay the German rate until the shop sets them apart itself.

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-built.md, docs/memory/commerce/tax-eu-standard-rate.md, docs/memory/commerce/zone-whole-country.md
