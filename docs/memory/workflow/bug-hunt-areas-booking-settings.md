---
name: bug-hunt-areas-booking-settings
description: The bug hunt of Settings › Bookings (2026-12-05, PR #13667): services, staff, rules, weekly hours and exceptions in booking_settings.php; what it fixed, what read clean, what was left and why
module: booking_settings
---

## What was the area?
- `includes/fn/booking_settings.php` and how `includes/settings/bookings.php` / `bookings.save.php` use it. Earlier hunts: the visitor's side (`bug-hunt-areas-booking-visitor.md`); the rule boxes, the staff line's week order and the Messages line (2026-12-04, `ui/booking-settings-rule-boxes.md`).

## What did it fix? (PR #13667)
- A service name, description or widget text with a "<" that opens no tag ("Kids <12", "We <3 you") lost it and everything after: `pg_booking_settings_plain()` keeps it, takes tags out again until nothing changes.
- A deposit naming a product past the first 2000 by name was drawn as "No product", so every save of the pane was refused with "Choose the product": `pg_booking_settings_deposit_products()` adds the named products.
- A Reminders figure that was no whole number 1-168, or a fourth one, was dropped without a word: the save refuses the box (`pg_booking_settings_reminders_bad()`).

## What read clean?
- The price box both ways and its round trip with the site's separators; the policy reader's bounds and defaults; the hours grid (00:00 as 24:00, one-box ranges, overlaps merged); exception rows (past days dropped, later row wins, grouped back by equal hours); the new member's days (Monday bit 0, as `ws_workweek()`); the error drawers; the fold, staff and service lines; the Messages row.

## What was left, and why?
- A break (`before`, `after`) above 480 or unreadable is clamped, not refused: `test_booking_settings_service_clean` pins the clamp, so it is the chosen behaviour.
- A stored `step_minutes` the select does not offer (25, 180) would be saved back as 0; only this screen writes the policy and offers fives up to 120, so no running site holds one.
- A day with more ranges than the screen shows (two a weekday, one an exception) loses the rest on save; nothing writes such a day (the template step writes one range).
