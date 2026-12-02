---
name: structured-data-switch
description: The structured data switch (config.strutured_data): where it sits, when JSON-LD is not emitted, and that a new installation starts with it on
---

## Where is the setting and when is JSON-LD not emitted?
- The `strutured_data` key is in the SEO card (not in E-Ticaret - there it was invisible on a site with e-commerce off). Only settings that produce structured data (site JSON-LD, merchant) are tied to the key with `collapse-switcher`; the share image/logo that feeds OG is NOT tied.
- The page-describing JSON-LD splice (`BlogPosting`/`Organization`/breadcrumb/custom) is not produced in e-mail and edit mode; silent when `STRUTURED_DATA` is off (the constant's spelling is broken but consistent - do not fix).

## What does a new installation start with?
- Structured data on: the installer's last step `structured_data` (`pg_install_owed_step()`, beside `image_preview` in `pg_install_owed_keys()`) sets `config.strutured_data = 1` for a starter site, guarded by `install_column_exists()`. Its line: "Switched on structured data for search engines".
- The column's default stays 0: a running site, an upgrade and a restored backup keep their value. No new setting, no schema change.
- Owner (2026-12-01): `workflow/decisions-made-product-137.md` (poll 17). Test: `tests/install_owed_test.php`. Last steps in general: `install-owed-steps.md`.
