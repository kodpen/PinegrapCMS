---
name: design-template-clinic-places-map
description: Clinic template 1.4.0 (TR16): the Map of places block over the Practice Places list on the contact page, its form and links, the features forms and maps, the queue left out
---

## What did 1.4.0 add?
- Contact page section "Getting Here" (search anchor `getting-here`, topics map, directions, parking): the palette's Map of places block drawn in PHP in `pinegrap-clinic.php` with the block's structure, classes, `data-pg-map*` attributes and its fade-in motion, then the `practice_places` form list (each place's name and the way there). places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Practice Places collection of the private `place_entry` page ("Add a Practice Place" in the staff bar and the Staff Area's shortcuts): name, phone, address, opening hours, `latitude` / `longitude` (number kind), `getting_here`. One sample place (Main Practice) is written at Publish.
- Links to the section: "How to get here" in the contact page's Visit the practice box (`#getting-here`) and in the footer's Visit us column (`{{page:contact}}#getting-here`). The box's parking line is labelled "Parking", so the search marks the section, not the line.
- The block's rules come from `pg_design_template_user_styles(array('locations-map'))`: the template's first `assets` entry; it has no rules of its own.
- `features`: `forms`, `maps`; Publish switches on those that are off ([[design-template-features]]). No shop.
- Same pattern as the Salon and Law maps ([[design-template-salon-shop-map]], [[design-template-law-offices-map]]); field ids `cl-place-*`, search box `cl-map-q`. `$input` took a seventh parameter for extra attributes (step, min, max).

## Why is the walk-in queue not on the site?
- `queue.php` needs a place id (`?place=<id>`); a template has no placeholder for one and a fresh site has no queue place, so any link would be dead. The PR names it under "Needs from the designer", as the Salon's did.

## Which tests cover it?
- `tests/design_template_clinic_test.php` (`test_design_template_clinic_places_map`); the collection-forms test names `place_entry`.
