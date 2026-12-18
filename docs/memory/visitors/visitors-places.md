---
name: visitors-places
description: The places and devices section of the Visitors overview (includes/visitors/places.php): country and city top lists, device and first/return split bars, where a place comes from
---

## What does the section show?
- Countries and cities: the top 10 values of `pg_visitor_breakdown('country' | 'city', …)` with visits and their share of all the period's visits (not of the visits that know a place). An empty value is never listed.
- Under the lists one line: "A country is known for N of M visits: it comes from the visitor's connection, and an order's billing address replaces it." N is every visit but those with an empty country (`pg_visitors_places_known($rows, $total)`). The country breakdown is read `PG_VISITORS_PLACES_COUNTRY_DEPTH` (300) deep, past every country code; it once read 11 rows and added up the valued ones, so a site with visits from many countries showed far too few known (bug hunt 2026-12-01).
- DB-IP credit after that line while a visit is located and the location database exists (`visitor-country-db-ip-credit.md`).
- Cities list empty while some visit has a country: one line under it, "Cities are only recorded when the site runs behind Cloudflare with "Add visitor location headers" turned on." (`pg_visitors_places_city_hint($known, $city_rows)`, pure; the setting keeps Cloudflare's English label as a var). No line when a city exists or no visit is located.
- Devices: one bar of segments desktop, mobile, tablet and unknown, with a legend of visits and share; first and return visits likewise (`first_visit` values `1` and `0`).
- No visit in the period: the section frame with `pg_visitors_empty()`. An unknown dimension (`pg_visitor_breakdown()` false for `device`) draws nothing.

## Where does a visit's country and city come from?
- `init_tracking()` (`includes/fn/seo.php`) stores `country` = `pg_geo_country_code()` (edge country header, server variable or the IP country list) and `city` = `pg_geo_city()` (`includes/geo.php`, Cloudflare's `CF-IPCity` only, `ui/dashboard-v2-visitmap-card.md`). A completed order then overwrites both with the billing address (`billing_information.php`). So the country is known for nearly every visit, the city only behind Cloudflare with "Add visitor location headers" on.
- Until #14750 the note said a place "is saved from the billing address a visit gives", wrong on a site with few orders, and an empty Cities list gave no reason (bug #14750, PR number in the PR that fixed it).
- `pg_visitors_places_country_label()` names a two-letter code with `pg_geo_country_name()` (panel language); anything else is shown as stored.

## How is the unknown part counted?
- `pg_visitors_places_split($rows, $total, $labels)` (pure): named values matched without regard to case; the unknown part is the period's total visits minus the named ones, so an empty value, an unnamed value and the summary's rest row (never listed by the breakdown) all land there. It is listed only when it has visits; a total under the named visits is raised to them, so no share goes over 100 %.
- Shares: one decimal under 10 %, whole from 10 % up, `< 0.1 %` for a part too small to show (`pg_visitors_places_share_text()`).

## What does the stylesheet hold?
- The `places` block of `assets/css/pg_visitors.src.css`: two auto-fit grids, the split bar (`.pg-visitors-split`, segment colours `.pg-visitors-split-0`…`-5` from the `--pg-*-ink` tokens, unknown in a faded secondary ink) and its legend; `.pg-visitors-places-hint` drops the bottom margin of the Cities line so the visits note below keeps one gap.
- Tests: `tests/visitors_places_test.php`.
