---
name: booking-services-offered
description: Which services a visitor may ask the booking widget for: those a widget draws on a page the visitor may open; what counts as a page, what holders and links keep
module: booking_offered
---

## Which services may a visitor ask for?
- Those a booking widget offers on a page that visitor may open. One function answers it, `pg_booking_offered()` (`includes/fn/booking_offered.php`). Architect (2026-12-28).
- Two doors take a service's number from a visitor and ask it, both behind `booking_slots.php`: `pg_booking_slots_request()` (month, day, hold) and `pg_booking_confirm_request()`. A service not offered gets the answer of one that does not exist: error `service`, with words that say to sign in again or reload (`pg_booking_not_offered()`). A new door that takes such a number asks it too.
- Stricter than a product of a private page on purpose: that rule is about what may be seen, a booking is an act, and an act asks what its page asks; the free hours follow it. The two are not made alike. Architect (2026-12-28).
- Staff (role under 3) may ask for every service.

## What does a widget offer?
- What it draws: the widget is drawn and its `data-pg-booking-service` numbers are read (`pg_booking_offered_drawn()`). It has no setting that chooses services, it offers every bookable one; a design leaves one out only by a value condition on the row, and then that one is not offered by it.

## Which pages count?
- Any page whose drawing carries the widget: its own code, its style or the folder's inherited one (computer and phone), a page region, a common region, a custom layout, a component at any depth, an enabled pop-up that opens there, and the variants of a running experiment (counted at the page they stand for).
- The page's folder answers as on the page itself: private, guest, registration, membership; a form's confirmation page opens for the session that sent the form. My account, its profile, view order and the affiliate form ask for a sign-in in any folder.
- A draft counts for whoever may view it. The Recycle Bin and archived folders count for nobody.
- A course lesson counts by its folder; whether the lesson has opened yet is not asked.
- An embedded page is the same page: its folder decides.

## What stays outside the rule?
- The holder of a booking moves it, cancels it and pays its deposit by the booking's own link, also when the service is no longer offered ([[booking-manage]], [[booking-move]]). A confirmation sent again for a booking already made is answered as before.
- A booking link the shop sent offers what the shop chose with it (`pg_booking_link_services()`, [[booking-link-page]]), also on a site with no booking widget.
- The panel and the API work in the staff's or the application's name.

## What does it cost?
- The pages are read once per content change, not at each tap: which widget stands on which pages is kept in `data/cache/booking-offered.json` with the page cache generation (`pg_page_cache_generation()`), the version and an hour's age (`PG_BOOKING_OFFERED_TTL`). Who may open a page is asked every time and never kept.
- The place finding is `includes/fn/menu_use.php`'s, the same that says where a menu stands. A site with no booking widget reads no page.
- Tests: `tests/booking_offered_test.php`, one process per visitor over an SQLite site with a widget in each place.
