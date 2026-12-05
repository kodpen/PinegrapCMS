---
name: bug-hunt-areas-api-store
description: The bug hunt of the external API's store reference data (shipping methods, zones, countries, states, currencies in includes/api/resources/store.php): what it fixed and read clean
---

## What was the area?
- `includes/api/resources/store.php` read-only routes: shipping methods and their zones, tax zones, countries and states, the currencies a visitor can see prices in, and their tests.
- Not touched: `store_lookups.php`, `offers_create.php`, `campaign_profiles.php` (held by other PRs).

Related: docs/memory/workflow/bug-hunt.md
