---
name: install-region-files
description: IB4a: the region files under includes/install/regions/ and their loader install_region.php; tr for Turkish, default otherwise; the 20 % VAT rate and its GİB source
module: install_region
---

## Which region does a language take?
- `pg_install_region_for_language()`: `tr` takes `tr.php`, any other language (and an empty or unknown one) `default.php`. No country field on the installer (`plans/install-baseline.md`).

## What does a region file hold?
- One array: `country` (the `default_selected` code), `transit_days` (all 240 codes in the baseline's order), `states` (country code, code, name, optional `plate_code`), `currencies` (one `base`), `tax_zones` (name, `tax_rate`, country codes, state codes by country), `config` (timezone, date and time format, the sample address, `ecommerce_tax_exempt`).
- Currency and tax zone names are `array('string' => English)`: written through `lang()` in the site's language, Turkish added with `tr_add.php`. Codes, state names and the sample address are written as the file has them.
- `default.php` is `english_default`'s rows after every version, `tr.php` `turkish_default`'s (US states and the Texas zone kept, Kaliforniya as the dump spells it), measured on a sandbox 2026-12-11.
- Zones, shipping methods and excluded transit dates are not in it yet: step IB4b adds them to the same files.

## Which VAT rate does tr.php carry, and from where?
- 20 %, the general KDV rate since 2023-07-10 (Presidential Decision 7346), read on 2026-12-11 from GİB's own rate table (cdn.gib.gov.tr "kdv-oranlari.pdf", article 1 (1) a). The Turkish dump had 18 %, the rate of 2021.
- When the general rate changes, `tr.php`'s Türkiye Sales Tax `tax_rate` changes with it, from GİB's page; a running site keeps its own row.

## How is it written, and what does it refuse?
- `pg_install_region_write($language)` runs `pg_install_region_statements()` on a database loaded from `includes/install/baseline.sql`, after the words (`install-seed-words.md`). False when the file has a problem (`pg_install_region_problems()`), on the first failed query, or when `states`, `currencies` or `tax_zones` already hold a row: a running site or a second run is never written to.
- Rows link by code: a state's country, a tax zone's countries and states. A zone's links follow its INSERT and take `LAST_INSERT_ID()`.

## How was it checked?
- Tests: `tests/install_region_test.php` (language choice, every file whole and covering the baseline's 240 countries, the tr rate, the statements).
- Sandbox (IB4a PR): baseline loaded into two empty databases, words and region written in `en` and `tr`; the English rows equal an `english_default` install's, the Turkish ones a `turkish_default` install's but the currency names in Turkish and the rate 20 %.
- Called by IB5's new installer path; the classic sample site and a restored backup do not call it.

Related: docs/memory/platform/install-baseline-build.md, docs/memory/platform/install-seed-words.md, docs/memory/plans/install-baseline-steps-2.md
