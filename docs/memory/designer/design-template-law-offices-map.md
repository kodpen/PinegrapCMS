---
name: design-template-law-offices-map
description: Law Firm template 1.2.0 (TR4): the Map of places block over the Offices list on the contact page, the Add an Office form, its links, the features forms and maps
---

## What did 1.2.0 add?
- Contact page section "Getting Here" (search anchor `getting-here`, topics map, directions, offices, parking): the palette's Map of places block drawn in PHP in `standard.php` with the block's structure, classes and `data-pg-map*` attributes and its fade-in motion, then the `firm_offices` form list (each office's name and the way there). places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Offices collection of the private `place_entry` page ("Add an Office" in the staff bar): name, phone, address, office hours, `latitude` / `longitude` (number kind), `getting_here`. One sample office (Head Office) is written at Publish.
- Links to the section: "How to get here" in the contact page's Our Office box (`#getting-here`) and in the footer's Our Office column (`{{page:contact}}#getting-here`).
- The block's rules come from `pg_design_template_user_styles(array('locations-map'), …)`.
- `features`: `forms`, `maps`; Publish switches on those that are off ([[design-template-features]]). No shop: the firm still sells nothing online.
- Same pattern as the Salon's map ([[design-template-salon-shop-map]]); field ids `lw-place-*`, search box `lw-map-q`.

## Which tests cover it?
- `tests/design_template_law_assembly_test.php` (`test_law_template_offices_map`, the features and the `getting-here` anchor); the page-key lists of the law, law standard and law account tests and the collection-forms test name `place_entry`.
