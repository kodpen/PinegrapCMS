---
name: install-baseline-steps
description: Steps IB1-IB8 of the plan install-baseline (claim as [plan:install-baseline] <step>): census, baseline builder, words, region, the installer's new path, sample pictures, turkish_default leaving
---

## Which steps?
Each waits for the one before it; IB3 and IB4 both wait for IB2 and share no file.

- IB1 (M) The census of the starter dumps, in `platform/install-baseline-census.md`; no product code.

- IB2 (M) The builder `tools/build_install_baseline.php` and the baseline file.

- IB3 (M) Words: the language-bound values written through `lang()`.

- IB4 (M) Region: the country data files and a language's default.

- IB5 (M) The installer's new path for a template or "later". Screen step.

- IB6 (S) The "Sample pictures" folder of a new site.

- IB7 (M) `turkish_default` leaves the package.

- IB8 (S) Close-out (`install-baseline.md`).

## What does IB1 find?
- For each table of `english_default` after the versions have run, and each row of `turkish_default` that differs: needed to run, sample data or classic page content; its text bound to the language or the region. `pg_idt_remove_starter()` and `pg_idt_remove_starter_leftovers()` already name the page-bound tables.
- Its lists are what IB2 empties, IB3 writes and IB4 moves. A table it cannot place goes to the architect.

## What does IB2 build?
- On a database: install `english_default` with the screen's own code, run the versions, remove the starter's content with the two removal functions, empty the census's sample and log tables, blank its language and region values, write structure and kept rows to `includes/install/baseline.sql` with its version. No starter file is copied.
- Built on a sandbox, committed by the step that changes it and at a release. CI has no database: its check reads the file (it parses, names a released version, holds no row of a content table).
- The sandbox test, named in the PR: a site installed from the baseline and dumped again equals it; its schema equals an `english_default` installation's.

## What do IB3 and IB4 write?
- IB3, `includes/fn/install_seed.php`: every value of the census's language list in the language of the Language step: the `config` texts, the names of arrival dates, shipping methods, referral sources, contact groups and folders. A value typed on the screen (site name) wins.
- IB4, `includes/install/regions/<country>.php`, an array: country, states, tax zone, currency, time zone, date and time format; `tr.php` from `turkish_default`'s rows, `default.php` from `english_default`'s. `pg_install_region_for_language()`: `tr` takes `tr`, any other language `default`.

## What does IB5 change? (screen)
- "A new site" with a template or "later" loads the baseline, then IB3, IB4 and the owed steps as today; `pg_idt_remove_starter()` is not called on this path. The run's lines (`platform/install-run-screen.md`) show "Words and region" where the versions ran.
- The classic sample site loads `english_default` for every language. Under its link on the Design step, when the language is not English, one quiet help line: "The classic sample site is in English."
- The Language step no longer mirrors a starter folder (`pg_install_starter_folder()`). Never touched: `platform/install-overview.md`, "What must a change never do?".
- The step installs in Turkish, English and one more language on a sandbox, each with a template, "later" and the classic site.

## What do IB6 and IB7 do?
- IB6: a folder "Sample pictures" in the File Manager of a new site on the new path, 10 to 15 pictures; a poster-like one is an Artifact Canvas document, its texts drawn in the site's language (`core/picture-text-translation-draw.md`). It waits for the architect's list of pictures, written here.
- IB7: the tests that read `turkish_default` take it from `tests/fixtures/`; `tools/setup_sandbox.sh` and `tools/check_docker.sh` no longer name the folder; it is deleted from the repository. Kept: the reserved names in `includes/fn/backup.php`, a running site's folder. It waits for the owner's answer (`install-baseline.md`).
