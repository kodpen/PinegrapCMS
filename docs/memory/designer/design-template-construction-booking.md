---
name: design-template-construction-booking
description: Construction Firm 2.1.0 (TR27): a free site visit booked at a free time on book_online beside the quote request, features, sample site visits and hours
---

## What did 2.1.0 add?
- `book_online` (public, "Book a Site Visit Online", name `book-a-site-visit`, in `quotes.php` after `quote`): widget `booking_slots` (`regionType => booking`, `'tree' => 'starter'`) in a card, beside "Rather ask first?" linking `{{page:quote}}` and the Office Hours box; section id `cn-book-online` (search section, `_fx` fade on view).
- The quote page's side column starts with "Pick a free time now" linking `{{page:book_online}}`. The footer's For Clients column links the booking page after "Request a Quote".
- `booking` key: three free services, as the quote page says the visit is free (Site visit for a renovation 60 min, for a new building 90, for a repair 45); staff hours Mon–Fri 09:00–17:00, inside the office's 8:00–18:00 ([[design-template-booking]]).
- `features`: `forms` ([[design-template-features]]). No shop: a contractor sells nothing online.

## Why beside the quote request?
- The quote request stays for plans and photos, a larger project or a day the widget does not offer, as BK10 left every trade's form ([[booking-templates]]). Its "Would you like a free site visit?" question stays too. An installed design is not changed; only a design opened from 2.1.0 has the page.

## What was not built?
- Nothing was missing: the booking widget covers the visit. The site's address is asked by the widget's details step, not a field of its own.

## Which tests cover it?
- `tests/booking_templates_test.php` (construction: `quote` and `book_online` link each other), `tests/design_template_booking_test.php` (17 templates place the widget), the construction page-key lists in `design_template_construction_test.php`, `…_quotes_test.php` and `…_public_test.php`; the Turkish-word tests want "keşif" in the new titles.
