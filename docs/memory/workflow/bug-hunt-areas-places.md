---
name: bug-hunt-areas-places
description: Bug hunt of the "Map of places" block and the country district lists (2026-12-06, #13944): three faults fixed, what read clean
---

## What was the area?
- `includes/fn/places.php`, `places.php`, `place_coordinates.php`, `includes/fn/place_list.php`, `place_map.php`, `place_tiles.php`, `assets/js/pg_map.js`, `includes/geo/places/` and their tests. The earlier hunt of the same code: `bug-hunt-place-map.md`.

## What did it fix? (#13944)
- `places.php` gave up to 500 records of a list that shows fewer: the list's "one per submitter", offset and "at most" were not applied (`pg_place_list_records_sql()` takes the list's settings).
- The answer's order ignored the list's second order and its record statistics (most viewed, most commented, newest activity), so a capped list gave other records than it shows (`pg_place_list_order()` now builds the list's order).
- The district suggester read a pick list's option value as a plate number: in the panel's verified address (values are state ids) Delaware (id 10) turned the Turkish suggestions on as Balıkesir and Ankara (id 76) ranked Iğdır's districts first (`prov()` in `pg_places_suggest_script()`).

## What read clean?
- `TR.json`: 81 provinces, every province's district count matches the official list (973), spellings of renamed districts (Eyüpsultan, Kahramankazan, Ortahisar, Altınordu).
- The save path: a spelling is written only for a district listed once in the given İl; a district of another İl or an unknown one is kept as typed and noted, never refused.
- The Photon call: https only, no redirect followed, the site's host or the public one; tile addresses are fetched by the browser only (https, host checked, no quotes).
- `place_coordinates.php`: token, the record screens' rule; the typed-address lookup's gates and bounds.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/place-list.md, docs/memory/commerce/tr-place-list.md
