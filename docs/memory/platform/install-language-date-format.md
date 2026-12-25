---
name: install-language-date-format
description: A new site's date order and clock by its language (pg_software_language_catalog(), CLDR); an English site's date order by its country (month_first in countries.php)
module: install_region
---

## Which date order and clock does a new site start with?
- Its language's: `date_format` and `time_format` of the language's entry in `pg_software_language_catalog()`. `en` is `month_day` and `twelve_hours`; `tr`, `de`, `es` and `fr` are `day_month` and `twenty_four_hours`.
- `pg_install_region_config()` lays the two over the region file's `config` when `pg_install_region_statements()` writes it. The region file's own two values are used only for a language outside the catalogue.
- Time zone, country, currency, tax and shipping are the country's (`install-region-files.md`).
- Before (PR #18417), a German, Spanish or French site started with "12/23/2026" and "3:05 PM".

## In which date order does an English site start?
- Architect (2026-12-24): in its country's: day first, but month first in the United States with its territories (AS, GU, MP, PR, UM, VI), Canada and the Philippines. The clock stays 12-hour. Before, an English site in Sydney or London started month first.
- The list is `month_first` of `includes/install/countries.php`, from CLDR 49.1 (`main/en-*`, the long date). CLDR has the Marshall Islands and Burundi in it too; the decision leaves them out.
- `pg_install_region_config()` reads it for `en` alone. No country named: the language's home country, month first as before.

## Where do the values come from?
- Unicode CLDR 49 (npm `cldr-dates-full`, `main/<code>/ca-gregorian.json`, the short date and short time patterns): `M/d/yy` and `h:mm a` for `en`, day first and `H` or `HH` for the other four.
- A language added to the catalogue brings its own two values, read from there; `tests/install_region_test.php` fails for a catalogue language it does not list.

## Which sites does it reach?
- Only a new installation from the baseline (a template or "later"). The classic sample site, a restored backup and a running site keep their values; no upgrade step.

Related: docs/memory/platform/install-region-files.md, docs/memory/core/language-first-day.md, docs/memory/core/software-languages.md
