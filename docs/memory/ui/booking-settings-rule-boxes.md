---
name: booking-settings-rule-boxes
description: Settings › Bookings, Booking rules number boxes (Lead time, Booking horizon, Hold, Cancellation window): an empty box keeps its value, a bad one is refused with its bounds
module: booking_settings
---

## What does the save do with a rule number box?
- `bookings.save.php` reads Lead time, Booking horizon, Hold and Cancellation window through the pure `pg_booking_settings_policy_numbers($posted, $stored)` (`includes/fn/booking_settings.php`, `test_booking_settings_policy_numbers`).
- An emptied box keeps the stored value.
- A minus sign, a decimal, text or a value outside the box's bounds (0-43200 min, 1-730 days, 2-60 min, 0-720 hours) is refused: "Type a whole number from {var:1} to {var:2}." on the box, and the save writes nothing.
- A Lead time as long as the Booking horizon or longer (`pg_booking_settings_lead_beyond_horizon()`) is refused on Lead time: "The lead time must be shorter than the booking horizon, or no time can be booked." Before (Settings › Bookings hunt) it saved, and the widget offered no time at all.

## What does Times offered list?
- 0 (the service's length), 5, 10, 15, 20, 30, 45, 60, 90, 120, and the stored step when it is none of them (`pg_booking_settings_step_choices()`). Before, a step written by an older build or by hand (25, 240) matched no option, the select showed its first, and the next save of any rule reset it.

## Why?
- Before (bug hunt 2026-12-04) the posted text went straight into `pg_booking_settings_policy_clean()`, which reads anything unreadable as the lowest value: a cleared Booking horizon offered visitors one day only, a cleared Hold kept a time two minutes. The boxes are `type="number"` without `required`, so the browser posts an empty box.
- The reader keeps its rule (unreadable stored values read as the lowest bound); only the save checks the boxes. Same rule as the page form's number boxes (`ui/page-form-number-ranges.md`).

Related: docs/memory/ui/booking-settings.md, docs/memory/ui/page-form-number-ranges.md
