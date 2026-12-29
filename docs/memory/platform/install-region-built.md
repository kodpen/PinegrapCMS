---
name: install-region-built
description: A new site in a country without a region file: currency and time zone from countries.php (ISO 4217, CLDR, IANA), no tax or shipping; the suggested country; currencies the shop cannot hold
module: install_region
---

## What does a country without a region file start with?
- `pg_install_region_build()`: the country selected and named in the site's address, its currency as the only one (rate 1), its time zone, its own states where its addresses require one (`install-region-states-data.md`), no tax zone, zone or shipping method, the tax exempt box off. Before #19692 such a site had the dollar, Texas sales tax of 8.25 % and United States time.
- Until the owner makes a zone and a method, a shippable product cannot be checked out: the checkout says no shipping method serves the address. The first zone made takes every product that is in none (`includes/fn/store_zones.php`).
- Its prices hold their tax, but in the United States and Canada (`commerce/prices-with-tax-switch.md`); where no tax zone is, that changes no amount.
- The tax's name on documents (`erp_tax_name`) where it is not VAT: `commerce/four-tax-countries-hunt.md`.
- Units: pounds and inches in the United States and Liberia, kilograms and centimetres in every other country (`pg_install_metric_country()`, owed step `metric_units`; `commerce/product-screen-units-and-commission.md`).
- Unchanged by the country: clock and the week's first day (the language's; so is the date order but in English, `install-language-date-format.md`), automatic tax by the buyer's country (off).

## Where do the currency and the time zone come from?
- `includes/install/countries.php`, 243 countries and 151 currencies; its header names the sources: ISO 4217 list one (published 2026-09-17) for code and decimals, Unicode CLDR 49.1 for names and signs, IANA zone.tab 2026f for the zone. Read only while a region is written or a country checked (some 250 KB of memory, freed after).
- A newer list: compare every row, change the file's date, and add a new name's wording in all four languages: the name is written once, at installation.
- Two currencies in the list: the country's own (BTN, HTG, PAB, LSL, NAD, VES), only El Salvador USD. "No universal currency": Antarctica USD, Palestine ILS, South Georgia GBP.
- A sign that ends in a letter carries a no-break space ("CHF 120.00"); `currencies.symbol` holds 10 characters.
- The country's zone is zone.tab's first, or the capital's where the table goes by geography (AU, BR, CA, RU, UA, UZ).

## Which time zone does the site get?
- The one asked for when PHP knows it, whichever country it lies in: it is the person's own. An unknown name, an offset ("+03:00") or an abbreviation ("CEST", which `date_default_timezone_set()` refuses) gives the country's. A PHP without the old names (Debian's tzdata without tzdata-legacy) does not know "Asia/Calcutta", which Chrome sends.

## Which country is suggested?
- `pg_install_country_suggest($language, $accept_language)`: the region of the browser's first language, the one with the highest weight (`de-AT` AT, `zh-Hant-TW` TW), else the language's home country; `es-419` and a code the table lacks (AN) count as none.

## Which currencies does the shop not hold fully?
- Amounts are hundredths. BHD, IQD, JOD, KWD, LYD, OMR, TND have three decimals: 1.255 cannot be stored.
- A base currency without decimals (JPY, KRW, CLP) prints whole amounts ("¥1,200", `commerce/whole-unit-currency-printing.md`), but tax and percentages are not rounded to whole units: that is done for a market cart only (`commerce/market-currency-whole-units.md`).
- `pg_currency_decimals()` agrees with the list for every other code; `tests/install_region_country_test.php` holds the two together.

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-currencies.md, docs/memory/plans/install-asks-country.md
