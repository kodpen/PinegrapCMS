---
name: dashboard-v2-visitmap-home
description: Visitor map card: home is the site's own country, "abroad" is measured against it, a foreign country 1.5 times ahead turns the card to the world map (#14751)
---

## Which country is home?
- The site's own: `pg_erp_store_country()` (`countries.default_selected`), passed by `pg_dashboard_v2_card_visitmap()` as `$own`. The country with the most located visits only while the site names none. Home never moves to a foreign country.
- `$own` is read as the maps key it by `pg_dashboard_v2_visitmap_own()`: a code the maps know stays, anything else is read as a country's name (`pg_sales_map_iso_code()`). The countries row's code is the operator's to edit; a row coded "TÜRKİYE" matched no visit's ISO code, so every visit read as abroad ("abroad 100%") and the world map was drawn.
- Chosen by the pure `pg_dashboard_v2_visitmap_home($by_country, $own)` in `includes/dashboard/v2/cards/visitmap.php`: returns `home` and `world`.

## How is "abroad X%" counted?
- Located visits not from the home country over all visits with a known country, by visits, never orders. The sub line has no "of N located visits" part: it was proposed and is not in the owner decision.

## When does the world map replace the home country's map?
- When the busiest foreign country has at least 1.5 times (`PG_DASHBOARD_V2_VISITMAP_AHEAD`) the home country's located visits, or has any while home has none. The card then draws the world map with the "Countries" bars (`dashboard-v2-visitmap-world.md`); the abroad share still counts against home.

## Why?
- Owner (2026-12-10, issue #14751): "abroad" is always measured against the site's own country; the busiest country only while it is not set; a foreign country 1.5 times ahead draws the world map, home does not move; the measure is visits. Recorded in the decisions list, product part 199.
- Symptom: home was the busiest country, so a Turkish site with the United States ahead (about 750 of 2,800 located visits, Türkiye about 110) showed "abroad 73%" counted against the United States.
- Pinned in `tests/dashboard_v2_visitmap_test.php`.

Related: docs/memory/ui/dashboard-v2-visitmap-card.md
