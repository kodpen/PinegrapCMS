---
name: visitor-location-hunt
description: Bug hunt of the visitor location (IP to country) (2026-12-05, #13779): three faults fixed, the issue opened (#13781), what read clean
---

## What did the hunt read?
- `includes/geo.php` (the request-time lookup), `includes/fn/geo.php` (when the database is needed, the fetch, the build, the settings note) and the callers: `job.php`, the firewall's country restriction (`waf.php`, `includes/settings/firewall*.php`), the language redirect and its screen, markets (`includes/fn/markets_site.php`), audience conditions, visitor tracking (`includes/fn/seo.php`), the settings dialog's save (`settings_pane.php`, `backend.src.js`).

## What did it fix (#13779)?
- An enabled market prices visitors by country, but `pg_geo_db_needed()` did not count it: a market site without Cloudflare never got the database and priced everyone in the base currency. Now `pg_geo_db_needed_by()` (pure) counts `pg_markets_on()` beside the redirect and the restriction.
- A failed download was added as a notice, which the settings dialog shows in its green "saved" toast. `pg_geo_db_refresh_message()` now makes it a warning at the top of the pane.
- A database file shorter than its header's count (a build cut off by a full disk) answered every address past the cut with the last record read. `pg_geo_db_search()` refuses such a file, and the build checks both files with `pg_geo_db_file_complete()` before `meta.json` names them.

## What became an issue?
- #13781: an audience condition on the country (`__audience_country`) does not make the database needed, so on a site without Cloudflare it never matches; finding the condition in the page trees is the designer's part.

## What read clean?
- The record merge (holes, overlaps, sub-/64 IPv6 ranges, the ends), the binary search, IPv4-mapped addresses, the edge-header trust rules, the server-module rule.
- The firewall save refuses a code that is not ISO (`UK`, `EL`), so a typed alias cannot sit in the list unmatched.
- The "Download the location database now" button (Visitors and privacy › Location database) reaches the save: the dialog adds the clicked button's name to the posted form.

## What was left?
- The firewall save judges the operator's own country before the first download at its end, so the first save with no database checks an unknown country; the panel stays open (`waf/waf-country-panel-exemption.md`) and the card then says the country is refused.
- Visitor statistics and the Visitor map read the country too, but do not make the database needed; whether they should fetch it is a product question nobody has asked.

Related: docs/memory/waf/waf-geo-country-lookup.md, docs/memory/commerce/market-site-prices.md
