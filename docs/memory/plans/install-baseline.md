---
name: install-baseline
description: Plan (owner 2026-12-11): a new site starts from one language-free baseline, its words and region in the chosen language, its content from a template; the classic sample site English only
priority: 6
---

## What is asked?
- Owner (2026-12-11, said to the architect directly, `workflow/decisions-made-product-203.md`): no starter dump per language; the classic sample site in English only; outside it everything in the chosen language; nothing running breaks; the screen still restores a backup; a classic installation still runs the versions.

## What is there today? (measured 2026-12-11)
- Two starter folders, `english_default` (26 MB) and `turkish_default` (28 MB), dumps of 2021-05-17 with 141 tables. A new installation loads one (`pg_install_starter_for_language()`) and runs every version since.
- With a template the Design step then removes the starter's 181 pages, 50 page styles, 144 menu items and 169 common regions again (`platform/new-site-census-leftovers.md`).
- The dumps differ in three things: words (about 15 text columns of `config`, the names of rows), region (states 62 / 143, tax zone states 1 / 82, currencies 6 / 7, time zone, date and time format) and sample rows (orders 0 / 90, visitors 0 / 3221, contacts 0 / 7).
- All 56 templates carry their own pictures (`includes/design_templates/<id>/`) and, with a shop, their own sample products through `lang()`; none reads a starter file.

## What is built?
- The baseline: one file, the state a template installation reaches today (starter loaded, versions run, starter content removed), without sample rows, words or region. A tool builds it, never a hand, so it cannot part from the upgrade chain.
- It records the last released version: a new installation reruns the open version's steps, which are written to be rerun (`release/migration-step-helpers.md`), so a step added after the build is not skipped. Built from a release it runs none.
- Words: the installer writes every language-bound value through `lang()` in the chosen language. A new language costs a language file.
- Region apart from language: one data file a country (states, tax zone, currency, time zone, formats). Turkish takes Türkiye, every other language the values `english_default` gives today, so no site starts differently than now.
- Content: the template, or "later" (`platform/install-design-later.md`).

## Which paths does the installer have then?
- A template or "later": baseline, words, region, then the template as today.
- The classic sample site: `english_default` and every version, as today, whatever the language.
- A backup, the command line and Docker: as today.

## What does the old starter name answer on the command line?
- Owner (2026-12-11, poll 101, `workflow/decisions-made-product-206.md`): `PG_INSTALL_STARTER=turkish_default` is accepted as an old name once the folder is gone. The classic sample site of `english_default` is installed with the software language Turkish: what the screen gives for Turkish with the classic sample site.
- `PG_INSTALL_LANGUAGE` wins when it is set. The output gains one line: the name is an old one and the sample content is English. The run does not fail for it; the help text names `english_default` alone.
- A `turkish_default` folder that is still in `data/backups` is loaded as today.
- Not built here: the new path on the command line, which the owner sees coming with one-click installers and Docker (same file, "What comes later?"). Not asked: a country field on the installer.

## What is not built?
- A dump for any language; a change to a running site, a restored backup or their `data/backups` folders; the classic site's removal; the starter's sample products, contacts, calendars, orders and files on the new path.

## Close-out
- IB8: the lasting lines go to `platform/install-overview.md`, `platform/starter-site-defaults.md` and `release/release-status.md`; both plan files are deleted.
