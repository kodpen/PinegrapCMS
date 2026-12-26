---
name: settings-location-database-row
description: Site Settings › Visitors and privacy › Location database: the one row with its state, DB-IP credit and download button; the line Countries and the language redirect keep instead
module: geo, privacy_settings_fold
---

## Where is the location database shown and downloaded?
- In one row, Site Settings › Visitors and privacy › Location database (`pgset-location-database`, after Interest score): what it is and who reads it, where this request comes from, the month, size and day of the copy, DB-IP's credit and "Download the location database now" (`geo_db_refresh`, answered by `privacy.save.php`). Drawn by `pg_geo_settings_note()` (`includes/fn/geo.php`), called there alone.
- Before, the note and the button stood in both Firewall and HTTPS › Countries and Languages and Translation › Automatic Language Redirect, and a shop using only markets found them on neither of its own screens.

## What does the row say while closed?
- `pg_privacy_fold_location_database($version, $date, $needed)`: "List of 2026-12 · downloaded on …", pill Ready; without a database "Not downloaded; no setting needs it yet" (Not ready, grey) or "Not downloaded, and a setting needs it" (Not ready, amber; `pg_geo_db_needed()`). It never asks for attention: the general job fetches a needed database by itself, and behind Cloudflare the country comes without it.
- The pill is Not ready, not "Not downloaded": in German that pill covered the row's name at 390 px.

## What do the two cards keep?
- One line, `pg_geo_settings_lead($text)`: how the setting finds the location, "There is no location database yet." while there is none, and the link "Open Location database". No button and no credit there: neither card shows results of the list.
- Saving a country restriction or a redirect by location still fetches the first copy (`pg_geo_db_refresh_for_screen($liveform, false, …)`).

## Where does the reader land?
- After the download, on the row: the dialog opens it again, also under the warning of a failed one (`settings-modal-save-place.md`). On the page path the button's `formaction` carries `#pgset-location-database`, which the browser keeps over the redirect.
- An old link to the button (`#geo_db_refresh`, on any settings address) lands on the row (`pg_settings_legacy_anchors()`). The search finds it by location, country, geo, geolocation, geo ip, geoblocking; Countries and Automatic Language Redirect keep their own words.
- Tests: `tests/settings_location_database_row_test.php`, `tests/settings_privacy_fold_test.php`.

Related: docs/memory/ui/settings-privacy.md, docs/memory/waf/waf-geo-country-lookup.md, docs/memory/visitors/visitor-country-db-ip-credit.md
