---
name: design-template-cafe-booking-map
description: Cafe template 1.3.0 (TR2): the "Book a Table Online" page with the booking widget, the Map of places over the Café Places list on the contact page, features and booking key
---

## What did 1.3.0 add?
- Page `book_online` (name `book-a-table-online`, title "Book a Table Online", public): the booking widget `booking_slots` with the starter tree, beside "Rather ask first?" linking the request form `reservation` and the cafés' hours. Not "Book Online": its Turkish is "Online Randevu", an appointment, wrong for a table.
- The reservation page gains a "Pick a free time now" box linking it; the footer's Guests column lists it. The header's "Book a Table" still opens the request form.
- `booking` key: Table for two (60 min), Table for four (90), Meeting table (60), all free; every day 08:00–21:00, inside the Old Town and Riverside hours ([[design-template-booking]]).
- `features`: `forms`, `maps`. Not `commerce`: the café sells at its counters; the catering deposit product is made only where the shop is already on.

## Why does the booking page keep the request form beside it?
- The widget books a service at a free time and cannot choose the café, the terrace or a group of nine or more; the request form does, with its status and messages ([[booking-templates]]).

## How does the contact page show the cafés on a map?
- Section "Getting Here" (search anchor `getting-here`) under the contact form: the Map of places block in PHP with the palette block's structure and `data-pg-map*` attributes, then the `cafe_places` form list (name and the way there). places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Café Places collection of the private `place_entry` page (staff bar "Add a Café to the Map"): name, phone, address, hours, `latitude` / `longitude` as number fields, `getting_here`. The three cafés of `$cafes` (each now with `lat`, `lng`, `way`) are its sample records.
- The contact box's "How to get here" link points at the section. The block's CSS comes from `pg_design_template_user_styles(array('locations-map'))`, the template's first `assets` entry; its own look is a later step.
- The same parts as the Salon's 1.3.0 map ([[design-template-salon-shop-map]]).

## Which PR?
- #13403.

## Which tests cover it?
- `tests/design_template_cafe_test.php` (`test_design_template_cafe_places_map`, `test_design_template_cafe_book_online`), `tests/booking_templates_test.php` (the cafe in the list), `tests/design_template_booking_test.php` (15 templates), `tests/design_template_collections_test.php`.
