---
name: design-template-cityhall-booking-calendar-map
description: City Hall 2.1.0 (TR26): desk appointments booked online, the city calendar (first template with calendar_view), accessibility statement, service points on a map; no walk-in queue
---

## What did 2.1.0 add?
- `book_online` (public, "Book a Desk Appointment", in `requests.php` after `staff_meetings`): widget `booking_slots` (`regionType => booking`, `'tree' => 'starter'`) in a card, beside "No need to come in?" linking `request` and `meet`, and "Before you come" (ID, five minutes early, access needs in the booking's note). Search section `#cy-book-online`, `_fx` fade on view.
- The meet page's side column starts with "Pick a free time now" (`$cy_book_box`); the service points page has a "Skip the wait at the desk" band (booking, and the contact page's `#getting-here`); the footer's For Residents column links the booking page.
- `booking` key: three free desks (Citizen desk 15 min, Civil registry desk 20, Building permits desk 30), staff hours Mon–Fri 08:30–17:30 as `$city['hours']` ([[design-template-booking]]).
- `features`: `forms`, `calendars`, `maps` ([[design-template-features]]). No shop.

## How is the calendar placed?
- `calendar` ("City Calendar", in `notices.php` after `event`): widget `city_calendar`, `calendar_view` with `'tree' => 'starter'`, config `default_view => monthly`, `week_start => monday`, `event_page_id => {{tab:calendar_event}}`; no `calendar_ids`, so every calendar of the site shows. Search section `#cy-calendar`.
- `calendar_event`: widget `city_calendar_event`, `calendar_event_view`, starter. Out of the sitemap.
- The Events page header links the calendar and the calendar links back. The Events collection stays: the calendar is for the dates staff keep under Calendars (council sessions, public days, closures). Since 2.2.0 Publish fills an empty calendar from the `events` key ([[design-template-events-key]]): Council session, Concert in the City Hall foyer, Residents' meeting, Bulky waste collection day.

## What does the accessibility statement say?
- `accessibility` (public, `standard.php` after `contact`, footer's City Hall column): a sample-text note, the WCAG 2.2 AA aim, four cards of help in the buildings rising on view (step-free entrance, hearing loop, sign language through the booking's note, easy-read papers), what is not accessible yet, and "Report a Barrier" opening `request?topic=` with `$other_topic`. Search section `#cy-accessibility`. No fixed date.

## How does the contact page show the service points on a map?
- Section "Getting Here" (search anchor `getting-here`) after the form: the Map of places block drawn in PHP as the Real Estate one (`standard.php`, `$map_block`, search box `cy-map-q`), then the `service_places` form list. The Contact Details card links `#getting-here`.
- The list reads the Service Points collection of the private `place_entry` page (staff bar and Staff Area shortcut "Add a Service Point to the Map", form `place_form`, fields `cy-place-*`); the City Hall itself is written at Publish. The fixed `$service_points` cards of the service points page stay.
- The block's rules: `locations-map` added to `pg_design_template_user_styles()`.

## Why is the walk-in queue left out?
- As Salon and Clinic: `queue.php` needs `?place=<id>`, and a template has no placeholder for a queue place; the PR names it under "Needs from the designer" ([[design-template-salon-shop-map]]).

## Which tests cover it?
- The page and widget lists of the `design_template_cityhall_*` tests, `tests/booking_templates_test.php`, `tests/design_template_booking_test.php`, `tests/design_template_collections_test.php`.

Related: docs/memory/designer/design-template-cityhall.md, docs/memory/designer/booking-templates.md, docs/memory/designer/design-template-realestate-booking-map.md
