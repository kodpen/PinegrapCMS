---
name: install-baseline-why
description: Why a new site starts from one language-free baseline (owner 2026-12-11): the installer's three paths, what was not built, the old starter name on the command line
module: install_first_day
---

## What did the owner ask?
- Owner (2026-12-11, said to the architect directly, `workflow/decisions-made-product-203.md`): no starter dump per language; the classic sample site in English only; outside it everything in the chosen language; nothing running breaks; the screen still restores a backup; a classic installation still runs the versions.
- Before it: two dumps of 2021-05-17 (`english_default` 26 MB, `turkish_default` 28 MB, 141 tables), every version run after them, and with a template the starter's 181 pages, 50 styles, 144 menu items and 169 common regions removed again (`new-site-census-leftovers.md`).

## What was built instead? (plan install-baseline, IB1-IB7, closed 2026-12-11)
- The baseline `includes/install/baseline.sql`: the state a template installation reached, without sample rows, words or region; a tool builds it, never a hand, so it cannot part from the upgrade chain (`install-baseline-build.md`). It records the last released version, so a new site reruns the open version's steps (`release/migration-step-helpers.md`).
- Words: every language-bound value and the 240 country names through `lang()` in the chosen language (`install-seed-words.md`). A new language costs a language file, never a dump.
- Region apart from language: by the country, its own file or a region built for it (`install-region-files.md`, `install-region-built.md`).
- Content: the template, or "later" (`install-design-later.md`); a "Sample pictures" folder (`install-sample-pictures.md`).
- The census that sorted every table: `install-baseline-census.md`.

## Which paths does the installer have?
- A template or "later": baseline, words, region, the open version's steps, then the template (`install-baseline-path.md`).
- The classic sample site: `english_default` and every version, whatever the language.
- A backup, the command line and Docker: their folder, as before.

## What does the old starter name answer on the command line?
- Owner (2026-12-11, poll 101, `workflow/decisions-made-product-206.md`): `PG_INSTALL_STARTER=turkish_default` installs `english_default` with the software language Turkish, with one note line; `PG_INSTALL_LANGUAGE` wins. Detail: `install-starter-turkish-old-name.md`.

## What was not built, and what comes later?
- Not built: a dump for any language; a change to a running site, a restored backup or their `data/backups` folders; the classic site's removal; the starter's sample products, contacts, calendars, orders and files on the new path.
- Later: the new path on the command line, which the owner sees coming with one-click installers and Docker (`decisions-made-product-206.md`, "What comes later?"). A country field on the installer was not asked then; the owner chose it on 2026-12-23 (poll 406, `workflow/decisions-made-product-327.md`; the field: `install-country-field.md`). Where no country is given a site takes its language's home country.

Related: docs/memory/platform/install-overview.md, docs/memory/workflow/decisions-made-product-203.md
