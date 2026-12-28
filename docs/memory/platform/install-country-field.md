---
name: install-country-field
description: The installer's first step asks the country (IC2): the Country select, the line that says what the site starts with, the hidden time zone, the refusal, the Summary's Country, Currency and Time zone
module: install_country
---

## What does the first step ask?
- "Language and country": the language tiles, under them "Country", a select of the 240 countries named in the chosen language and in its order, and one line that says what the site starts with. Before, only the language was asked and it chose the region. The step line still says "Language".
- "Restore a backup instead" hides the field, and a backup and the classic sample site bring their own country: posted for them it is not checked, and only the classic site's legal documents read it (`commerce/order-legal-documents-install.md`).

## Which country is chosen at first?
- `pg_install_country_suggest()` (`install-region-built.md`), worked out for every offered language. Another language suggests again (`PGInstall.countryFor()`) until the person changes the select. A browser whose first language names a region (`en-US`) suggests that country under every language.

## Where does the line come from?
- `pg_install_country_starts()` (`includes/fn/install_country.php`): each region file's own tax (`pg_install_country_tax()`: of the whole country, else of one state, named, or of most or part of it, as in Spain), its sample methods that serve the country, its currency and time zone. A new region file is said right with no change here; nothing names a rate.
- The page holds it all as JSON (`#pg_country_data`, some 50 KB): sentences with `{currency}` and `{place}`, names in every language, the places of the time zones. `pg_install_country_line()` and `PGInstall.countryLine()` fill the same sentence.
- The wordings are read a language shard at a time: `lang()` in five languages would keep some 20 MB each and the installer has 128 MB (`install-memory-limit.md`).
- A place is intl's name for the zone ("Zürih"), else the last part of the zone's name. PHP knows names intl does not ("localtime"): `setTimeZone()` answers false on 8.3 and throws on 8.6, so it is caught.

## What is posted, and what is refused?
- `install_country`, `install_timezone` (the browser's, empty without a script), the names the command line posts (`install-command-line.md`). `pg_install_country_refusal()`: a country not in the list is refused before the database is touched, said in the run's fault and under the field. No field at all: the language's home country. A time zone PHP does not take: the country's, and the line says that one.
- An empty `design_template` posted together with a country becomes "later": without scripts nothing chooses a design, and the empty value installed the classic sample site in dollars whatever country was picked. The language tile posted is the language, for the same reason.

## What survives what?
- Back, a failed step and "Try again": the form. A form that comes back: its posted country. A reload before the first post: `sessionStorage` (`pg_install_country`: language, country, whether the person chose it), forgotten once the site is installed.

## How is it drawn?
- From 576 px the panel's searchable select (`pgCombobox`, `ui/pg-combobox.md`); a phone keeps the browser's own. `aria-describedby` names the line and the fault; `aria-invalid` goes on the drawn button (`control()` in `pg_install.js`).
- Without a script the line cannot follow the select, so it starts with the country it is about.
- The Summary: Country with Change; Currency and Time zone follow it and have none. "Words and region" of the result names language, country, currency and time zone.
- Tests: `tests/install_country_field_test.php`.

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-built.md, docs/memory/platform/install-screen-frame.md
