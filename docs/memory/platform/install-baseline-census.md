---
name: install-baseline-census
description: Census of the starter dumps after every version has run (2026-12-11, 2026.11.0): how it was measured, the four lists and where each table went; start file of the install-baseline-census cluster
---

## How was it measured?
- Cloud sandbox, MariaDB 10.11, code of `development` on 2026-12-11 (open version 2026.11.0): `turkish_default` installed by `tools/setup_sandbox.sh`, `english_default` by `php install/index.php install` into a second database. Each install loads its dump and runs every version; no template, no removal.
- Both have 477 tables; the raw dumps 141. 88 tables hold rows in the English install, 111 in either. The other 366 are empty after the versions: structure only, nothing to sort.
- The rows of each table were compared without `*timestamp`, `*user_id` and `updated_at` columns.

## Which lists does it give?
- Needed to run (IB2 keeps the rows): `install-baseline-census-run.md`.
- The `config` row, column by column (IB3's words, IB4's region, the rows it points at): `install-baseline-census-config.md`.
- Sample data (IB2 empties): `install-baseline-census-sample.md`.
- Classic page content (`pg_idt_remove_starter()`, `pg_idt_remove_starter_leftovers()` and what they leave): `install-baseline-census-classic.md`.
- The rows of `turkish_default` that differ, by language or region (IB3, IB4): `install-baseline-census-turkish.md`.

## Which rows does the installer write itself, so the baseline holds none?
- `user` (the administrator), `log` (the dump's two lines plus "The software was installed"), `dashboard_layout` (the administrator's).
- Also `config_text` (`new_installation`, `zones_whole_country_told`, `ecommerce_kvkk_enabled`), the "Order Shipped" profile of `email_campaign_profiles` (`pg_install_order_shipped_mail()`, id 9 on the English install), `config.hostname`, `path`, `software_language`, the site name and the administrator's e-mail. IB2 empties `user`, `log` and `dashboard_layout`; the installer writes them again.

## Which tables does every list leave open?
- None was left unplaced. One scope question went to the architect with the IB1 PR (`## Decision question`): IB4's region file names no zones, shipping methods or transit dates, and IB3's word list no country names (`install-baseline-census-turkish.md`).

Related: docs/memory/plans/install-baseline.md, docs/memory/platform/new-site-census-leftovers.md, docs/memory/platform/install-starter-leftovers.md
