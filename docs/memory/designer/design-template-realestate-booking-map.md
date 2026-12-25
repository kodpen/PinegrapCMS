---
name: design-template-realestate-booking-map
description: Real Estate template 1.1.0 (TR5, #13413): a viewing booked at a free time on book_online beside the request, the Map of places over the Office Places list, features, sample viewings
---

## What did 1.1.0 add?
- `book_online` (public, "Book a Viewing Online", in `requests.php` after `viewing`): widget `booking_slots` (`regionType => booking`, `'tree' => 'starter'`) in a card, beside "Rather ask first?" linking `{{page:viewing}}` and the office hours; search section `#book-online`, `_fx` fade on view.
- The viewing request page's side column starts with "Pick a free time now" linking `{{page:book_online}}` (`$request_page`'s `$before` boxes). The footer's Clients column links the booking page.
- `booking` key: three free services (Viewing of a flat 30 min, of a house or villa 45, of an office or shop 30), staff hours Mon–Fri 09:00–19:00 and Sat 10:00–16:00 as the office hours; Sunday is "by appointment", so no hours ([[design-template-booking]]).
- `features`: `forms`, `maps` ([[design-template-features]]). No shop: a home is not bought through a cart.

## How does the contact page show the office on a map?
- Section "Getting Here" (search anchor `getting-here`) after the form: the Map of places block drawn in PHP as the Salon's (`standard.php`, `$map_block`, search box `re-map-q`), then the `office_places` form list. The Contact Details card links `#getting-here`.
- The list reads the Office Places collection of the private `place_entry` page (staff bar "Add an Office to the Map", form `place_form`, fields `re-place-*`): name, phone, address, hours, `latitude`, `longitude` (number kind), `getting_here`; the agency's office is written at Publish.
- The block's rules come from `pg_design_template_user_styles(array('locations-map'), …)` beside the `pre-` rules.

## Which tests cover it?
- `tests/design_template_realestate_assembly_test.php` (`test_realestate_assembly_booking`, `test_realestate_assembly_offices_map`), `tests/booking_templates_test.php`, `tests/design_template_booking_test.php`, the page lists of the other realestate tests and `design_template_collections_test.php`.

## What did 1.2.9 change? (#20235)
- "Book a Viewing Online" on a listing's page sends its title into the booking's notes (`?about=`, [[booking-widget-confirm]]).
- The page of a home sold or rented shows "This home is no longer available." and the way to the listings in place of the viewing buttons: value conditions on `status` ([[widget-condition-rows]]).

Related: docs/memory/designer/design-template-realestate.md, docs/memory/designer/design-template-salon-shop-map.md, docs/memory/designer/booking-templates.md
