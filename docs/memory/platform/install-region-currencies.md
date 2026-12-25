---
name: install-region-currencies
description: A new site starts with its base currency only (its country's; the classic sample site USD), no rates fetched, no rate job; the 2021 rates of issue #15291 gone (PR #15352)
module: install_region
---

## Which currencies does a new site start with?
- Only its base currency: `tr.php` TRY, `default.php` USD, `de.php`, `es.php` and `fr.php` EUR, any country without a file its own (`install-region-built.md`), each at rate `1.00000`; the classic sample site's dump (`data/backups/english_default/sql.sql`) holds the USD row only. The store owner adds others from Store › Currencies (owner 2026-12-13, `workflow/decisions-made-product-223.md`).
- Symptom fixed (issue #15291, PR #15352): the files and the dump carried six other currencies at their 2021 rates (tr: 1 TRY = 0.15475 USD), so a 1,000 TL product showed as $154.75 to a visitor picking US Dollar.
- No rate is fetched at install and the `update_exchange_rates` job is not switched on; a running site keeps its rows (the write refuses a filled table), no migration step.
- With one currency every storefront picker (classic `get_update_currency_form()`, catalog and order layouts, `_pg_cart_currency_selector()`) draws nothing, even with Multi-currency on (sandbox, PR #15352).

Related: docs/memory/platform/install-region-files.md, docs/memory/workflow/decisions-made-product-223.md, docs/memory/commerce/currencies-hunt.md
