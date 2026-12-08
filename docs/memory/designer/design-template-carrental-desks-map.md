---
name: design-template-carrental-desks-map
description: Car Rental template 2.1.0 (TR25): the Map of places block over the Rental Desks list on the locations page, the Add a Desk form seeded with the three desks, its links, the features forms and maps
---

## Where is the map, and why not on the contact page?
- On the Locations page, as its last section before the booking band ("Desk Map", search anchor `cr-desk-map`, heading "All desks on the map"): a car rental's desks live there, each already with its own section (`cr-loc-<key>`), so a renter looks for the map there.
- The section takes the next grey/white turn after the three desk sections (`$desk_n`).

## What does it hold?
- The palette's Map of places block drawn in PHP in `pages_public.php` (structure, classes, `data-pg-map*` attributes, fade-in `_fx`), search box `cr-map-q`, then the `desk_places` form list (in `standard.php`: each desk's name and the way there). places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Rental Desks collection of the private `place_entry` page ("Add a Desk" in the staff bar and the Staff Area's shortcuts): name, phone, address, opening hours, `latitude` / `longitude` (number kind), `getting_here`; field ids `cr-place-*`.
- Publish writes every desk of `$locations` as a sample record: `$locations` carries `lat`, `lng` and `way` for that; hours are the desk's `hours` joined, the phone is the company's.
- The block's rules come from `pg_design_template_user_styles(…, 'locations-map')`; `features`: `forms`, `maps` ([[design-template-features]]).

## Which links lead to it?
- The Locations page header ("All desks on the map", `#cr-desk-map`) and the footer's Locations column (last link, `{{page:locations}}#cr-desk-map`).

## Which tests cover it?
- `test_carrental_assembly_desks_map` (`tests/design_template_carrental_assembly_test.php`), the features and highlights in `…_template_offered`; `place_entry` in `_test_cr_page_keys()`, the account test's lists and the collection-forms test; the footer test takes the map link as the last desk link.

## Why is the search box's id a prop?
- 2.1.1 (#14234): the box's id `cr-map-q` is the node's `id` prop; given in `_attrs` it was never printed (`_render_extra_attrs()`), and its label named nothing.

