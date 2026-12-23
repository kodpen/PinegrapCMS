---
name: design-template-dealership-booking-map
description: Car Dealership 2.1.0 (TR17, #13468): test drives and service visits booked at a free time on book_online, the Map of places over Showroom Places, features, sample services
---

## What did 2.1.0 add?
- `book_online` (public, "Book Online", in `requests.php` after `test_drive`): widget `booking_slots` (`regionType => booking`, `'tree' => 'starter'`) in a card, beside "One particular car?" linking `{{page:test_drive}}` and the showroom hours; search section `#book-online`, `_fx` fade on view.
- The test drive request's side column starts with "Pick a free time now" linking `{{page:book_online}}` (`$request_page`'s `$before` boxes). The service page's "Book a Service" opens `book_online` (it opened `contact`). The footer's For Buyers column links it as "Book Online".
- `booking` key: Test drive (30 min, free), Yearly service (120, $130 / ₺4,500), Tyre change (45, $25 / ₺800; per currency), Brake check (30, free); staff hours Mon–Fri 09:00–19:00, Sat 10:00–16:00. Sunday is the showroom's only, so no hours ([[design-template-booking]]).
- `features`: `forms`, `maps` ([[design-template-features]]). No shop: a car is sold in the showroom.

## How does the contact page show the showroom on a map?
- Section "Getting Here" (search anchor `getting-here`) after the form: the Map of places block drawn in PHP as Real Estate's (`standard.php`, `$map_block`, search box `dl-map-q`), then the `showroom_places` form list. The Contact Details card links `#getting-here`.
- The list reads the Showroom Places collection of the private `place_entry` page (staff bar and staff area "Add a Showroom to the Map", form `place_form`, fields `dl-place-*`): name, phone, address, hours, `latitude`, `longitude` (number kind), `getting_here`; the dealer's showroom (Izmir coast road) is written at Publish.
- The block's rules come from `pg_design_template_user_styles(array(…, 'locations-map'), …)` beside the `pdl-` rules.

## Which tests cover it?
- `tests/design_template_dealership_assembly_test.php` (`test_dealership_assembly_booking`, `test_dealership_assembly_showrooms_map`), `tests/booking_templates_test.php`, `tests/design_template_booking_test.php`, the page lists of the other dealership tests and `design_template_collections_test.php`.

Related: docs/memory/designer/design-template-dealership.md, docs/memory/designer/design-template-realestate-booking-map.md, docs/memory/designer/booking-templates.md
