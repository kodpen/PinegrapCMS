---
name: design-template-campsite-map
description: Campsite template 2.1.0 (TR24): Map of places over the Places on the Map list on the Getting Here page, the Add a Place to the Map form, links, features forms and maps
---

## What did 2.1.0 add?
- Getting Here page (`location`), section "On the Map" (search anchor `cp-park-map`) after the address band: the palette's Map of places block drawn in PHP in `pages_public.php` with the block's structure, classes, `data-pg-map*` attributes and fade-in motion, then the `park_places` form list (each place's name and the way there). places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Places on the Map collection of the private `place_entry` page ("Add a Place to the Map" in the staff bar and the staff area's shortcuts): name, phone, address, opening hours, `latitude` / `longitude` (number kind), `getting_here`. One sample place (Reception, from `$park`'s address, hours, phone and coordinates) is written at Publish.
- `features`: `forms`, `maps`; Publish switches on those that are off ([[design-template-features]]). Still no shop.
- The block's rules come from `pg_design_template_user_styles(array(…, 'locations-map'), …)`.
- Same pattern as the Law Firm's map ([[design-template-law-offices-map]]); field ids `cp-place-*`, search box `cp-map-q`.

## Why the Getting Here page and not the contact page?
- The template already has a page for where the park is (address, coordinates, "Open in maps", directions, park plan); the footer's address and the contact page's "Getting Here" button lead there. A second address block on the contact page would split it. A campsite's places are the reception, the gates and the like, not branches.

## Which tests cover it?
- `tests/design_template_campsite_assembly_test.php` (`test_campsite_assembly_places_map`, the features); the page-key lists of the campsite, campsite account and collection-forms tests name `place_entry`; the public test counts `park_places` and ignores the SVG namespace in its no-year check.

## Why is the search box's id a prop?
- 2.1.1 (#14234): the box's id `cp-map-q` is the node's `id` prop; given in `_attrs` it was never printed (`_render_extra_attrs()`), and its label named nothing.

