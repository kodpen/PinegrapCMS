---
name: design-template-marina-map
description: Marina template 2.1.0 (TR35): the Map of places block over the Harbour Places list on the Arriving page, the Add a Place to the Map form seeded with four places, its links, the features forms and maps
---

## Where is the map, and why the Arriving page?
- On the Arriving page (`arriving`), as its last section after "How to get here" ("Harbour Map", search anchor `mn-harbour-map`, heading "The harbour on the map"). The page already holds the radio call, the coordinates, "Open in maps" and the ways by land; the footer's address leads there. A second address block on the contact page would split it.
- The section is white: the directions band before it is grey.

## What does it hold?
- The palette's Map of places block drawn in PHP in `pages_public.php` (structure, classes, `data-pg-map*` attributes, fade-in `_fx`), search box `mn-map-q`, then the `harbour_places` form list (in `standard.php`: each place's name and the way there). places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Harbour Places collection of the private `place_entry` page ("Add a Place to the Map" in the staff bar and the staff area's shortcuts): name, phone, address, opening hours, `latitude` / `longitude` (number kind), `getting_here`; field ids `mn-place-*`.
- Publish writes the four places of `$places` (parts.php: Harbour Office, Fuel dock, Boatyard and crane, Car park, each with `lat`, `lng`, `way`) as sample records; the phone is the harbour's.
- The block's rules come from `pg_design_template_user_styles(…, 'locations-map')`; `features`: `forms`, `maps` ([[design-template-features]]). Still no shop.

## Which links lead to it?
- The arrival band's buttons on the Arriving page ("The harbour on the map", `#mn-harbour-map`) and the footer's "The Marina" column ("Harbour Map", `{{page:arriving}}#mn-harbour-map`).

## Which tests cover it?
- `test_marina_assembly_harbour_map` and the features in `test_marina_assembly_template_offered` (`tests/design_template_marina_assembly_test.php`); `place_entry` in `_test_mn_page_keys()`, the account test's lists and the collection-forms test; the public test takes `harbour_places` on `arriving` and ignores the SVG namespace in its no-year check.
