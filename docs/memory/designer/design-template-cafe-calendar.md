---
name: design-template-cafe-calendar
description: Café template 1.5.0: Events Calendar page with calendar_view and its Calendar Event page, links from Events & Workshops and the footer, the events key's four sample events, calendars in features
---

## What did 1.5.0 add?
- `calendar` (public, "Events Calendar") with the `calendar` widget: `calendar_view`, monthly, Monday first, every calendar of the site (no `calendar_ids`), `event_page_id` `{{tab:calendar_event}}`, its own empty message; a line under it links `events`. Built as the brewery's ([[design-template-brewery-calendar]]).
- `calendar_event` (public, out of the sitemap) with `calendar_event_view`. Both widgets keep the editor's layout (`'tree' => 'starter'`), wrapped with `$fade_in`.
- Links: "See the month in the calendar" under the Events & Workshops list, and "Calendar" in the footer's Guests list.
- The Events & Workshops list stays the Events form's records: the calendar does not read them.

## Which sample events?
- The `events` key ([[design-template-events-key]]): calendar "Café Events" with Live Music Evening (day 4, 19:30), Coffee Tasting at the Roastery (day 9, 10:00), Latte Art Workshop (day 16, 14:00) and Children's Baking Workshop (day 23, 11:00), within the cafés' booking hours.
- `features`: `forms`, `maps`, `calendars`.

## Which test covers it?
- `tests/design_template_cafe_test.php` (`test_design_template_cafe_calendar`, and the features in the places-map test); `tests/design_template_events_key_test.php` checks the key's shape.
