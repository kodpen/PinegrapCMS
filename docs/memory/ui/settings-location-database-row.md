---
name: settings-location-database-row
description: Site Settings › Visitors and privacy › Location database: the one row with its state, DB-IP credit and download button; the line Countries and the language redirect keep instead
module: geo, privacy_settings_fold
---

## Where is the location database shown and downloaded?
- In one row, Site Settings › Visitors and privacy › Location database (`pgset-location-database`, after Interest score): what it is and who reads it, where this request comes from, the month, size and day of the copy, DB-IP's credit and "Download the location database now" (`geo_db_refresh`, answered by `privacy.save.php`). Drawn by `pg_geo_settings_note()` (`includes/fn/geo.php`), called there alone.
- Before, the note and the button stood in both Firewall and HTTPS › Countries and Languages and Translation › Automatic Language Redirect, and a shop using only markets found them on neither of its own screens.
