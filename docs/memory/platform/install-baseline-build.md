---
name: install-baseline-build
description: IB2: includes/install/baseline.sql, how tools/build_install_baseline.php builds it, what it blanks for the words (IB3) and region (IB4) steps, its version, CI's check, the sandbox test
module: install_baseline
---

## What is the baseline file?
- `includes/install/baseline.sql`: `CREATE TABLE` of all 477 tables, `INSERT INTO` of the rows a site runs on, in key order, no `AUTO_INCREMENT=`. Header `-- version: <v>`; the `config` row carries the same `version`.
- Rows kept: `config`, `countries`, `arrival_dates`, `referral_sources`, `contact_groups` 1, 3, 4, `folder` 1, 284, `product_groups` 31, `next_order_number` 1001, `dashboard`; no other.
- Never hand-edited; rebuilt by a step changing it and at a release. Loaded: `install-baseline-path.md`.

## How is it built?
- On a sandbox (`tools/setup_sandbox.sh`), into an empty database: `PG_INSTALL_DB_HOST=localhost PG_INSTALL_DB_NAME=<empty> PG_INSTALL_DB_USER=pinegrap PG_INSTALL_DB_PASSWORD=sandbox php tools/build_install_baseline.php`.
- It installs `english_default` with `php install/index.php install` (every version runs), `data/config.php` emptied for the run and put back; a second process (`--stage=clean`) runs on `init.php`.
- The clean stage: `pg_idt_remove_starter()` on every page and style, `pg_idt_remove_starter_leftovers()`, then deletes the rows of `pg_install_baseline_empty_tables()` (classic, sample, installer's own, region), the folders but the root and `config.ecommerce_private_folder_id`, contact groups but `config`'s three, product groups but the root, and `config_text`'s three installer rows; `config.affiliate_group_offer_id` = 0.
- The two removal functions live in `includes/install_starter_removal.php` (gate `PG_INSTALL_DESIGN_TEMPLATE`), for the template request and the builder.

## What is blanked, and who writes it again?
- Blank = the column's default, else NULL, else '' or 0 (`baseline_blank()`).
- Words (IB3): `config` `title`, `meta_description`, `meta_keywords`, `organization_name`, `member_id_label`, `opt_in_label`, `ecommerce_tax_exempt_label`, `ecommerce_product_restriction_message`, `ecommerce_no_shipping_methods_message`, `membership_expiration_warning_email_subject`, `ecommerce_custom_product_field_1_label`.
- Words (IB3), rows: `arrival_dates` name, description (codes AT-ONCE, SDATE kept); `referral_sources` name, code (all 8, also Facebook, Twitter, Linked In); `contact_groups` name, description; `folder` `folder_name`; `product_groups` name, short and full description (`address_name` All_Product_Groups kept, as the Turkish dump does); `countries` name (all 240, codes kept).
- Region (IB4): `config` `timezone`, `date_format`, `time_format`, `organization_address_1`, `organization_city`, `organization_state`, `organization_zip_code`, `organization_country`, `ecommerce_tax_exempt`; `countries` `default_selected`, `transit_adjustment_days`; empty: `states`, `currencies`, `zones` and both xrefs, `tax_zones` and both xrefs, `shipping_methods` and its zone xref, `excluded_transit_dates`.
- Run state (the installer writes it): `url_scheme`, `hostname`, `path`, `software_language`, the three e-mail addresses, every `*_timestamp`, `last_modified_user_id`, the rollup cursors (the `*_done` flags stay 1). Row `timestamp` columns keep the build's time.

## Which version does it record?
- The row of `versions.php` before the newest (`--version=` overrides): the last released one, so a new site reruns the open version's steps. CI refuses the newest row, taken as the open version.

## How is it checked?
- CI, no database: `php tools/check_install_baseline.php` (`pg_install_baseline_problems()`): statements closed, only `CREATE TABLE` / `INSERT INTO`, the version rule and the `config` row's, no row of an empty-listed table. Tests: `tests/install_baseline_test.php`.
- Sandbox test (IB2 PR): load the file into an empty database, `--dump --out=<f>` gives the same bytes; `--dump --schema` of it equals that of an `english_default` installation.

Related: docs/memory/platform/install-baseline-census.md, docs/memory/plans/install-baseline.md
