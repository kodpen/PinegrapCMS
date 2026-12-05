---
name: design-template-homeservices-booking
description: Home Services 2.1.0 (TR31): a visit booked at a free time on book_online beside the visit request, features, sample visits and hours
---

## What did 2.1.0 add?
- `book_online` (public, "Book a Visit Online", name `book-a-visit-online`, in `visits.php` after `book`): widget `visit_slots` (`regionType => booking`, `'tree' => 'starter'`, slug `visit-times`) in a card, beside "Rather describe the job first?" linking `{{page:book}}` and the Opening Hours box (`$company` hours and phone); section id `hs-book-online` (search section, `_fx` fade on view).
- The visit request page's side column (`$visit_aside`) starts with "Pick a free time now" linking `{{page:book_online}}`. The footer's For Customers column links it after "Book a Visit".
- `booking` key: four free visits, as nothing is paid when a visit is booked (Plumbing visit 90 min, Electrical visit 90, Handyman visit 60, Home cleaning visit 240); staff hours Mon–Sat 08:00–19:00, the company's hours ([[design-template-booking]]).
- `features`: `forms` ([[design-template-features]]). The shop stays off: only the care plan and gift card pages need it.

## Why beside the visit request?
- The request stays for a larger job, an area outside the core ones or a day the widget does not offer, as BK10 left every trade's form ([[booking-templates]]). An installed design is not changed; only a design opened from 2.1.0 has the page.

## What was not built?
- Nothing was missing: the booking widget covers a visit. The area and the access notes are not widget fields; the request form keeps them.

## Which tests cover it?
- `tests/booking_templates_test.php` (homeservices: `book` and `book_online` link each other), `tests/design_template_booking_test.php` (17 templates place the widget), the page and widget key lists in `design_template_homeservices_test.php` and `…_visits_test.php`.
