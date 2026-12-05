---
name: design-template-architecture-booking
description: Architecture & Interiors Studio 2.1.0 (TR21): a free first meeting booked at a free time on book_online beside the consultation request, features, sample first meetings and hours
---

## What did 2.1.0 add?
- `book_online` (public, "Book a First Meeting Online", name `book-a-first-meeting`, in `enquiries.php` after `consultation`): widget `booking_slots` (`regionType => booking`, `'tree' => 'starter'`) in a bordered box, beside "Rather ask first?" linking `{{page:consultation}}` and the Studio Hours box; section id `ai-book-online` (search section, `_fx` fade on view).
- The consultation page's side column starts with "Pick a free time now" linking `{{page:book_online}}`. The footer's For Clients column links the booking page after "Book a Consultation".
- `booking` key: three free services, as the first consultation is free (First meeting at the studio 60 min, on a video call 45, First visit to your site 90); staff hours Mon–Fri 09:30–18:30, the studio's hours ([[design-template-booking]]).
- `features`: `forms` ([[design-template-features]]). No shop: a studio quotes per project.

## Why beside the consultation request?
- The request stays for a larger project or days the widget does not offer, as BK10 left every trade's form ([[booking-templates]]). An installed design is not changed; only a design opened from 2.1.0 has the page.

## What was not built?
- Nothing was missing: the booking widget covers the first meeting. Where to meet is the service chosen, not a field.

## Which tests cover it?
- `tests/booking_templates_test.php` (architecture: `consultation` and `book_online` link each other), `tests/design_template_booking_test.php` (17 templates place the widget), the architecture page-key lists in `design_template_architecture_test.php`, `…_enquiries_test.php` and `…_public_test.php`.
