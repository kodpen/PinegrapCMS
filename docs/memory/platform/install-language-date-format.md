---
name: install-language-date-format
description: A new site's date order and clock follow its language: date_format and time_format in pg_software_language_catalog(), from the CLDR data, laid over the region file's config
module: install_region
---

## Which date order and clock does a new site start with?
- Its language's: `date_format` and `time_format` of the language's entry in `pg_software_language_catalog()`. `en` is `month_day` and `twelve_hours`; `tr`, `de`, `es` and `fr` are `day_month` and `twenty_four_hours`.
- `pg_install_region_config()` lays the two over the region file's `config` when `pg_install_region_statements()` writes it. The region file's own two values are used only for a language outside the catalogue.
- Time zone, country, currency, tax and shipping are the country's (`install-region-files.md`): an English site in Britain starts with `month_day` and `twelve_hours`, the values of `en`.
- Before (PR #18417), a German, Spanish or French site started with "12/23/2026" and "3:05 PM".

## Where do the values come from?
- Unicode CLDR 49 (npm `cldr-dates-full`, `main/<code>/ca-gregorian.json`, the short date and short time patterns): `M/d/yy` and `h:mm a` for `en`, day first and `H` or `HH` for the other four.
- A language added to the catalogue brings its own two values, read from there; `tests/install_region_test.php` fails for a catalogue language it does not list.

## Which sites does it reach?
- Only a new installation from the baseline (a template or "later"). The classic sample site, a restored backup and a running site keep their values; no upgrade step.

Related: docs/memory/platform/install-region-files.md, docs/memory/core/language-first-day.md, docs/memory/core/software-languages.md
