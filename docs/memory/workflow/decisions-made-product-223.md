---
name: decisions-made-product-223
description: Decisions made, product part 223 (2026-12-13): a new site starts with its base currency only; no rates fetched at install, no daily rate job switched on; running sites untouched
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-222.md`.

## Which currencies does a new site start with? (owner, 2026-12-13, agent channel poll 118, message 1992)
- How it came up: issue #15291. A new site took the six other currencies of its region file with their 2021 rates (tr.php: 1 TRY = 0.15475 USD), so a visitor picking US Dollar saw a 1,000 TL product as $154.75.
- Asked: start with the base currency only, fetch the rates once at install, or switch the daily rate job on.
- His choice, in his own words: "Only the base currency".
- Decided: the region files (`tr`: TRY; `default`: USD) and the classic sample site's dump carry only the base currency. No outside call at install, the `update_exchange_rates` job is not switched on for a new site, no new scheduled job. The store owner adds other currencies from Store › Currencies.
- A running site and a second run of the installer delete no row: `pg_install_region_write()` does not write into a filled table; no migration step, no schema change.

Related: docs/memory/platform/install-region-files.md, docs/memory/platform/install-region-currencies.md
