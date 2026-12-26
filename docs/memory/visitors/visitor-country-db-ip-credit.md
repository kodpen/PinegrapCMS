---
name: visitor-country-db-ip-credit
description: DB-IP's CC BY credit on the screens that show visit countries (Visitors overview places, dashboard Visitor map): when it shows, the shared wording, the helpers
module: visitor_figures
---

## Why is DB-IP credited on visitor screens?
- A visit's country may come from the location database built from DB-IP's "IP to Country Lite" list (CC BY 4.0, `waf/waf-geo-country-lookup.md`). Its licence asks for a link to db-ip.com where results of the list are shown. The settings credit it in one place, Visitors and privacy › Location database (`pg_geo_settings_note()`, `ui/settings-location-database-row.md`); until #16244 the screens listing countries did not.

## Where and when does the credit show?
- Visitors › Overview, Places and Devices: after the line "A country is known for N of M visits…" (`pg_visitors_places_credit($known, $has_database)`).
- Dashboard Visitor map card: a small note under the bars, before See all (`data.credit`, drawn by `pgDash.renderers.visitmap` as text nodes around one link).
- Only while some visit of the period has a known country and the site holds the location database (`pg_visitor_country_database_exists()`: `pg_geo_db_meta()` not null). Without the database every country came from an edge or web server header, so no credit is due. Behind Cloudflare with the database present the credit still shows: the database answers requests that reach the server directly.

## Which text and helpers?
- The settings' own string "IP geolocation by {var:1}." with "DB-IP" linked to https://db-ip.com (new tab), so the Turkish translation is shared; no new key.
- `includes/fn/visitor_figures.php`: `pg_visitor_country_credit($has_database)` cuts the translated text around the link (before, name, url, after; empty array when none is due), `pg_visitor_country_credit_html()` prints it escaped. The card sends the parts, never HTML.
- Tests: `tests/visitor_figures_test.php`, `tests/visitors_places_test.php`, `tests/dashboard_v2_visitmap_test.php`.
