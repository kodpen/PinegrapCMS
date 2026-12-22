---
name: design-template-museum-refresh
description: Museum 2.1.0 (TR36): museum calendar, dated admission tickets, membership tiers that renew membership, gift product and page, accessibility statement, volunteering form, rated exhibition reviews
---

## What did TR36 add? (2.1.0, #13521)
- `features`: forms, calendars, commerce, tickets ([[design-template-features]]). Sample events since 2.2.0: [[design-template-music-school-museum-features]].
- `calendar` (public, events.php): `calendar_view` widget (monthly, week from Monday, every calendar of the site) opening `calendar_event` (`calendar_event_view`, out of the sitemap). Dates are events under Calendars; the Events collection stays as it was.
- Tickets: every `MUSEUM-TICKET-*` product carries `gives_tickets`, so with Tickets on each unit sold gives a ticket with its code. The Tickets page's step 2 says so.
- Membership: every `MUSEUM-MEMBER-*` tier carries `membership_days` 365 (`membership_renewal` on the product): a paid order renews the buyer's membership for a year.
- Gift: the Gifts group, `MUSEUM-GIFT` with `donation` true (the visitor types the amount in the cart; `$gift_prices` in parts.php is the suggested amount). Its page `donate` (shop, `requires` ecommerce) places `gift_catalog`.
- `accessibility` (public, standard.php): sample statement with a note to check it, WCAG 2.2 AA aim, what works, known gaps, other formats (links Contact Us and the visit page for access in the building), reporting a barrier.
- `volunteer` (public, standard.php): the Volunteer Offers form (role, days, about you, contact, consent linking privacy, CAPTCHA). It mails the site address (`email_volunteer_new`) and the sender (`email_volunteer_received`); no account is opened.
- Ratings: the `exhibition` page's comments carry `'rating' => true`, label Review; `exhibition_reviews` (newest first, threaded) draws the stars and the rating input.

## Where are they linked?
- Footer: Museum Calendar under Visit; Volunteer and Accessibility Statement under The Museum. The events page's toolbar links the calendar; the help center lists calendar, volunteering and the statement.
- The support page's Volunteer tile opens `volunteer` (the other tiles still open Contact Us). Public pages and shared parts never link `donate`: only the Membership page ("Rather give a gift?") does.
- New pages move on view through `_fx` (fade, slide-up stagger); no script of the template.

## Tests?
- `tests/design_template_museum_refresh_test.php`: features, version, product columns, gift page, calendar widgets and links, the two pages and the volunteer form and e-mails, rated reviews. The part tests and `_test_mz_page_keys()` list the new pages and widgets.

Related: docs/memory/designer/design-template-museum.md
