---
name: install-region-files
description: The region a new site takes by its country: the files in includes/install/regions/ (default, tr, de, es, fr), their loader install_region.php, what a file holds, tr's 20 % VAT and its source
module: install_region
---

## Which region does a new site take?
- The country's: `pg_install_region_for_country($country, $timezone)` returns the country's own file when `regions/` holds one (`default.php` is US; `tr.php`; `de.php`, `es.php`, `fr.php`: `install-region-euro-countries.md`; `au.php`, `ch.php`, `ca.php`, `in.php`: `install-region-own-states.md`; `ae`, `pl`, `cz`, `ro`, `gr`, `sa`, `mx`: `install-region-second-set.md`), else a region built for it (`install-region-built.md`).
- No country given: the language's home country (tr TR, de DE, es ES, fr FR, any other US).

## What does a region file hold?
- One array: `country` (the `default_selected` code), `transit_days` (all 240 codes in the baseline's order; left out, 0 for every country), `states` (country code, code, name, optional `plate_code`), `currencies` (the base currency only, rate 1).
- Then `tax_zones` (name, `tax_rate`, optional `taxes`: `commerce/tax-named-parts-zone.md`, country codes, state codes by country), optional `provincial_taxes` (Canada: `install-region-own-states.md`), `zones`, `shipping_methods` (`install-region-shipping.md`), `config` (timezone, date and time format: `install-language-date-format.md`, the sample address, `ecommerce_tax_exempt`).
- Currency, tax zone and zone names and a shipping method's name and description are `array('string' => English)`: written through `lang()` in the site's language, Turkish added with `tr_add.php`. Codes, state names and the sample address are written as the file has them.
- `default.php` is `english_default`'s rows after every version, `tr.php` `turkish_default`'s Turkish ones, measured on a sandbox 2026-12-11; its US states and the Texas zone went on 2026-12-25 (`install-region-shipping.md`). The US territory MP reads Northern Mariana Islands in both.

## Which VAT rate does tr.php carry, and from where?
- 20 %, the general KDV rate since 2023-07-10 (Presidential Decision 7346), read on 2026-12-11 from GİB's rate table (cdn.gib.gov.tr "kdv-oranlari.pdf").
- Architect (2026-12-11, agent channel message 1552): a new site must not start with a rate that is no longer in force; the rate is read from GİB's pages, never from memory.
- When the general rate changes, `tr.php`'s Türkiye Sales Tax changes with it; a running site keeps its own row.

## Which currencies does a new site start with?
- Only its base currency (`install-region-currencies.md`).

## How is it written, and what does it refuse?
- `pg_install_region_write($language, $country, $timezone)` runs `pg_install_region_statements()` on a database loaded from `includes/install/baseline.sql`, after the words (`install-seed-words.md`). False when the file has a problem (`pg_install_region_problems()`), on the first failed query, or when `states`, `currencies`, `tax_zones`, `zones` or `shipping_methods` already hold a row: a running site or a second run is never written to.
- Rows link by code: a state's country, a tax zone's or zone's countries and states. A tax zone's links follow its INSERT and take `LAST_INSERT_ID()`.

## How was it checked?
- Tests: `tests/install_region_test.php` (every file whole and covering the baseline's 240 countries, the tr rate, one base currency a file, the statements); `tests/install_region_country_test.php` (the country's region); `tests/starter_defaults_test.php` (the classic dump's one currency).
- Sandbox (IB4a PR): baseline loaded into two empty databases, words and region written in `en` and `tr`; the English rows equal an `english_default` install's.
- Called by the installer's baseline path (`install-baseline-path.md`); the classic sample site and a restored backup do not call it.

Related: docs/memory/platform/install-region-currencies.md, docs/memory/platform/install-region-shipping.md, docs/memory/platform/install-baseline-build.md, docs/memory/platform/install-seed-words.md, docs/memory/platform/install-baseline-why.md
