---
name: design-template-library-refresh
description: Public Library 2.1.0 and 2.2.0: study room booked online, sample events, calendar, Friends membership products, reference price, accessibility, volunteering, branches on a map
---

## What did 2.1.0 add?
- `calendar` ("Library Calendar", `events.php` after `events`): widget `library_calendar`, `calendar_view` starter, monthly, Monday first, `event_page_id => {{tab:calendar_event}}`, no `calendar_ids`, an empty-month text; beside it "Found a date?" with three steps rising on view. `calendar_event` (out of the sitemap): `library_calendar_event`, starter.
- Links to the calendar: the Events page header, the footer's Events column. Publish fills an empty calendar from the `events` key ([[design-template-events-key]]): Afternoon Book Club, Digital Help Drop-In, Meet the Author, Family Story Time.
- `accessibility` (`standard.php` after `contact`): sample-text note, WCAG 2.2 AA, four help cards rising on view, what is not accessible yet (Hillside's steps), Report a Barrier to the contact page. Footer's Members column, search section `#lib-accessibility`.
- `volunteer` ("Volunteer with Us"): four ways to help rising on view, the `volunteer_form` (fields `lib-vo-*`, `help_with`, `branch`, `free_days` boxes valued with `lang('Monday')` … `lang('Sunday')`, `skills`, consent linking `privacy`, CAPTCHA); notify the site e-mail, a thank-you message, no account. Linked from the footer and the about page's help band. My Account's "My Shifts": [[design-template-charity-volunteer-shifts]].

## Why is only the group study room booked online?
- Since 2.2.0 (#17508): `book_online` ("Book the Group Study Room", `rooms.php`), widget `booking_slots`, linked from the room request's side column, the spaces page and the footer. `booking` key: one hour or two, free, in the Central Library's hours ([[design-template-booking]]).
- A Bookings staff member takes one booking at a time, so the publisher stands for one room. The meeting room, activity room and community hall need the staff's word and keep the request form.
- Events carry no weekday, "evening" or season in their names, as Publish dates them by days after publishing.

## How is the map placed?
- Contact page section "Getting Here" (search anchor `getting-here`, from the template's `$search_sections`): Map of places drawn in `standard.php` (`$map_block`, search box `lib-map-q`), then the `branch_places` form list; the Contact Details card links `#getting-here`.
- The list reads Branches on the Map, the private `place_entry` page ("Add a Branch to the Map": staff bar, Staff Area shortcut; fields `lib-place-*`). Publish writes the three branches of `$branches`, which now carry `lat`, `lng` and `way`.
- `locations-map` added to `pg_design_template_user_styles()`.

## How is the membership product sold?
- The library card stays a free request. The catalog holds only the Friends group (`{{product_group:friends}}`): `LIB-FRIEND` and `LIB-FRIEND-FAMILY`, `membership_days` 365, not shipped (`membership.php`).
- `friends`, `product`, `cart`, `checkout`, `order`, `email_order` carry `requires => ecommerce`; the only way in from elsewhere is `friends_band` on the about page, a `catalog_listing` of the group's first product (its price; `max_results` 1, else page numbers show under it), which also needs the shop. A site without the shop shows no Friends link. Card and band show the lowest price of the last 30 days (`__reference_label`, `__reference_price`), hidden while there is none.

## What does Publish switch on?
- `features`: `forms`, `calendars`, `maps`, `commerce` ([[design-template-features]]).

## Which tests cover it?
- `tests/design_template_library_refresh_test.php`; the page and widget lists of the `design_template_library_*` tests (Friends in `…_membership_test.php`), `design_template_collections_test.php` (`place_entry`).

Related: docs/memory/designer/design-template-library.md, docs/memory/designer/design-template-cityhall-booking-calendar-map.md
