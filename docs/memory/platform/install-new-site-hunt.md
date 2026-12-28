---
name: install-new-site-hunt
description: Bug hunt of installing a new site from the baseline (2026-12-12): what was fixed, what read clean, what was left as an issue
module: install_first_day
---

## What was fixed?
- The US territory MP was "Northern Ariana Is" in both region files, the dumps' typo, in every new site's state list at checkout; now Northern Mariana Islands (`install-region-files.md`). Test: `test_install_region_us_territory_names_are_spelt_right`.
- The Language step's "An unfinished restore" alert told a new site cut during its run to "Choose the same backup"; a new site has none. `pg_install_unfinished_restore_hint($baseline)` (`includes/fn/install_first_day.php`) now tells it to install a new site again with a design template or with the design chosen later, the two that load the baseline. Test: `test_install_unfinished_restore_hint`.

## What was left?
- Issue #15291: the region files carried the 2021 exchange rates (tr: 1 TRY = 0.15475 USD). Fixed by #15352: a new site starts with its base currency only (`workflow/decisions-made-product-223.md`).
- The KVKK switch (`config_text` `ecommerce_kvkk_enabled`) is written '0' by step 11.0.271 before the owed legal documents step switches the documents on for a site in Türkiye, on every path; outside this area (`commerce/kvkk-notice-switch.md`).

## What read clean?
- `includes/fn/install_region.php`: problems check, statement order, the zone and method session variables, `LAST_INSERT_ID()` after the xref inserts (no xref table has AUTO_INCREMENT), the refusal of a second run.
- `includes/fn/install_seed.php`: every translated country, zone, tax zone, shipping method and currency name fits its column in en, tr and de; no two country names collide; rows are named by key.
- The baseline's `config` row points at no removed row (contact groups 1, 3, 4, folder 284; the retrieve-order page and the affiliate offer are 0); the 240 country codes are unique.
- The installer's baseline branch: no files or layouts copied, the three e-mail addresses, the second `software_language` write, words and region before the versions, `owed.baseline`; the template request's `baseline` note; the "Sample pictures" step; `pg_install_from_baseline()`.
- `tools/build_install_baseline.php` and `pg_install_baseline_problems()`: the version rule, the run-state and region blanks.

Related: docs/memory/platform/install-new-path-hunt.md, docs/memory/platform/install-baseline-path.md, docs/memory/platform/install-region-files.md
