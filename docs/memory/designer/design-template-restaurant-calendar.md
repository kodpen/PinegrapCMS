---
name: design-template-restaurant-calendar
description: Restaurant template 2.1.0: the Events Calendar page and its event page, the sample events on the events page's own days, the reference price line on the voucher cards
module: designer
---

## What did 2.1.0 add?
- `calendar` (public, "Events Calendar", `menu.php`): `calendar_view`, monthly, Monday first, every calendar of the site, opening `calendar_event` (`calendar_event_view`, out of the sitemap, with Reserve a Table and the way back). Both keep the editor's layout (`'tree' => 'starter'`) and fade in, as the Café's ([[design-template-cafe-calendar]]).
- Links: under the events list ("See the month in the calendar"), from the calendar back to the list, and in the footer's The Restaurant column.
- `features`: forms, commerce, maps, calendars. A voucher's card prints the reference price line ([[design-template-shop-reference-track]]).

## Which sample events?
- The `events` key ([[design-template-events-key]]) "Restaurant Events": `$calendar_events` in `parts.php` is made from `$events`, its day counted from `$event_on()`, so the calendar and the events page show one date. The events page stays the Events form's records; the two are not joined afterwards.

## What was opened?
- Sandbox, Turkish, published: calendar, its event page, events, vouchers, getting here at 1440 and 390 px, light and dark; the three palettes in both looks scanned with `pg_contrast.js`. Only the calendar widget's faded days of the next month are under 4.5:1; every template's calendar has them.

## Which tests cover it?
- `test_restaurant_refresh_calendar`, `test_restaurant_refresh_reference_price` (`tests/design_template_restaurant_refresh_test.php`).

Related: docs/memory/designer/design-template-restaurant.md, docs/memory/designer/design-template-restaurant-gift-cards-map.md
