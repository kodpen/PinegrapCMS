---
name: install-asks-country
description: Plan (owner 2026-12-23, poll 406): the installer's first step also asks the country; a region by country, not by language; region files for Germany, Spain and France; steps IC1-IC5
priority: 6
---

## Why?
- A language took its region: Turkish the Türkiye file, every other language the United States one. A site installed in German opened in dollars, with Texas sales tax (8.25 %), United States time and one shipping method "International"; a sale to Leipzig carried no VAT. Spanish and French take the same file.
- Owner (2026-12-23, agent channel poll 406): `workflow/decisions-made-product-327.md`.

## What is decided?
- The installer's first step asks the country beside the language; the installer keeps its five steps. The country is suggested from the language and the browser, and the person may change it.
- A country with a region file starts with its taxes and sample shipping: Türkiye today, then Germany, Spain and France.
- Any other country starts with its own currency and time zone, no tax zone, no zone and no shipping method; "Set up your site" then shows a shop its taxes and shipping as a step to do.
- The time zone is the browser's, whatever the country; a restored backup and the classic sample site are not asked. No schema step: a step that needs one stops and asks.

## Which steps? (claim as `[plan:install-asks-country] IC1 — …`)
Red tests first, every rule a pure function in `includes/fn/install_region.php`.
- IC1 (M) `free` The rule. `pg_install_region_for_country()`: a country's own file, else a region built for it.
  - The built region: the country, its ISO 4217 currency as the only currency (a data file read from the published list, named in the PR), the time zone given, `default.php`'s states, and no tax zone, zone or shipping method.
  - `pg_install_country_suggest($language, $accept_language)`: the region part of the browser's first language (`de-AT` gives AT), else the language's home country (tr TR, de DE, es ES, fr FR, en US).
  - `pg_install_region_write()` takes the country and the time zone; a time zone PHP does not know falls back to the country's first one. A file may leave `transit_days` out, which reads 0 for every country. `regions/default.php` and `regions/tr.php` are not edited here.
  - The command line: `PG_INSTALL_COUNTRY` and `PG_INSTALL_TIMEZONE`, both optional; without them the language's home country. Corrects `platform/install-region-files.md` and `install-baseline-why.md`.
- IC2 (M) after IC1: the screen, `install-asks-country-look.md`: `includes/install/language.php`, the posted fields and the call in `install/index.php`, the Summary's lines.
- IC3 (M) after IC1, beside IC2: `regions/de.php`, `es.php`, `fr.php`: the euro, the capital's time zone, one tax zone with the standard VAT rate, one home zone with one sample method as `tr.php` has it, a sample address.
  - Each rate is read on the day from the tax office's own page, named in the PR, never written from memory (`platform/install-region-files.md`); a test holds it equal to the EU list of `commerce/tax-eu-standard-rate.md`. The EU switch of automatic tax stays off.
  - States only where an address needs one: Spain's provinces from INE's list; Germany and France none. Names through `lang()`.
- IC4 (S) after IC2: "Set up your site" shows a shop with no tax zone or no shipping method the step "Taxes and shipping" as to do, and the go-live check names it (`ui/launch-journey-catalogue.md`); nothing new for a site that sells nothing.
- IC5 (M) after IC2: the command line, `install-asks-country-cli.md`.

When the last has landed the architect deletes this plan's files.

## What is not in the plan?
- The United States file's own sample: its Texas zone stays as it is.
- A change of country on a running site: Site Settings as today.
- More region files: each is a small PR of IC3's shape once a rate has been read from its tax office.

Related: docs/memory/workflow/decisions-made-product-327.md, docs/memory/platform/install-region-files.md, docs/memory/platform/install-five-steps.md
