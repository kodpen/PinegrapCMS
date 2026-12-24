---
name: install-baseline-path
description: IB5: a new site with a template or "later" loads includes/install/baseline.sql, then its words and region and the owed steps; the classic sample site loads english_default for every language
module: install_first_day
---

## Which source does a new installation load?
- `pg_install_from_baseline($starter_language, $design, $baseline_exists)` (`includes/fn/install_first_day.php`): a new site (the posted folder is a starter) with a design template or `later` loads the baseline. `standard` (the classic sample site), a post without the Design step's answer (the command line and Docker without `PG_INSTALL_DESIGN`) and a backup load their folder as before.
- The classic sample site loads `pg_install_classic_starter()`, `english_default`, whatever the language (owner 2026-12-11, `workflow/decisions-made-product-203.md`); the server takes it even when another starter is posted.
- The new-site card on the Language step always carries the classic folder; its `data-language` is the chosen language, used by the Design step's previews and the template's widget layouts. The script no longer mirrors a starter folder (`pg_install_starter_folder()` and `pg_install_starter_for_language()` are gone).

## How is the baseline loaded?
- Through the restore of `includes/fn/backup_restore.php` under the name `pg_restore_baseline_name()` (`:baseline`): `pg_restore_dump_path()` gives `includes/install/baseline.sql`, `pg_restore_step()` reads it, `get_site_backups()` never lists the name. An unfinished one shows as "A new site" on the Language step and is continued from the new-site card.
- No files or layouts are copied. The three e-mail addresses the baseline blanks (`email_address`, `ecommerce_email_address`, `affiliate_email_address`) are written without the `!= ''` guard the starter path keeps.

## What runs after the load?
- Once the configuration is written: `pg_install_seed_write()` (words, site name as title) and `pg_install_region_write()` in the chosen language, one run line "Words and region" with "<language's own name> · <region's country>" (`pg_install_words_region_detail()`); a failure is a warning line. `words_region` in the restore state keeps a request posted again from writing them twice.
- Then the open version's steps (the baseline records the last released version) and the owed steps as before, with the chosen language as the owed language.
- The owed legal documents step reads `owed.chosen_language` on every path, so a Turkish installation switches them on with the classic sample site too, while that path's other owed steps keep English (PR #15064, `commerce/order-legal-documents-install.md`).
- Among the owed steps, only on this path: the "Sample pictures" folder (`owed.baseline`, `install-sample-pictures.md`).
- A template's note carries `baseline`: `includes/install_design_template.php` then moves no page names aside and calls neither `pg_idt_remove_starter()` nor its leftovers; the screen draws no removal line. The note's language may be any two-letter code.
- `later` on the baseline: no pages at all until the New design window writes the first design; the site is closed meanwhile (`install-design-later.md`).

## Why is the language written twice?
- An old dump's `software_language` ENUM lacks codes added later (`de` until 2026.11.0); the installer's early non-strict UPDATE stored '' and a German classic site ended with no language. It is written again after the versions (IB5 PR).

## What did the sandbox show? (IB5 PR)
- Turkish, English and German, each with a template, `later` and the classic site, through the screen: a Turkish template site had Turkish words and country names, 143 states, the 20 % rate, 37 template pages and no starter page; German took the United States region then; it starts in Germany since #19692 (`install-region-built.md`).

Related: docs/memory/platform/install-baseline-build.md, docs/memory/platform/install-seed-words.md, docs/memory/platform/install-region-files.md, docs/memory/platform/install-five-steps.md
