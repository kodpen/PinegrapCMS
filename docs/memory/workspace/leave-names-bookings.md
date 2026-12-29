---
name: leave-names-bookings
description: A leave or day off saved on the Work Calendar, My calendar or the Planning Board over bookings already made: the notice with their number and its link, who gets it, where the count comes from
module: booking_settings
---

## What does the save of a leave say of bookings?
- The plan item is saved as before. When bookings of the people it covers have a part inside its days (a night from the evening before too, #23092), the notice reads "Saved, but bookings already made with <name> fall on these days: N. They still stand and the customers were told nothing." with a link "Open the bookings"; it stays 20 seconds. With no such booking: "The plan was saved.", as before.
- Kinds `leave` and `holiday` only, in all three scopes: chosen people, a department, the company. More than one person's bookings are one number, without a name.
- Same for the item's drawer and for "Mark a day of leave" in the day menus of the Work Calendar and the Planning Board (`planItemSaved()` in `workspace.js`). Saving a leave again names them again.

## Who gets it?
- Only who may see those bookings on the agenda (`pg_booking_agenda_user_scope()`): roles 0-2 all of them, a role-3 staff member their own; for anybody else the answer carries nothing of them, not even that there are any. A role-3 member with Takes bookings off has no agenda, so is told nothing.

## Where does the count come from?
- `pg_booking_settings_leave_bookings()` counts a booking once when a day it touches (`pg_booking_settings_day_parts()`) is off. Settings › Bookings (`pg_booking_settings_time_off_conflicts()`) asks each day's part of its own hours: 22:00-03:00 fits `18:00`-`24:00` and `00:00`-`03:00`. A visitor's hold is not counted. A holiday leaves a day out for which the member has special hours: they work then (`pg_booking_ws_ranges()`).
- `includes/workspace/leave_bookings.php` finds the staff, keeps them to the viewer's scope and adds `bookings` (text, label, url) to the answer of `ws_event_save`, inside `pg_panel_sent_once()`, so an answer given again says it too.
- The link opens the agenda's month list at the first such booking, narrowed to the member when there is one.

## What do the other ways say?
- `/away`, a day off added in the settings, the API and Pinegrap AI: [[leave-bookings-other-ways]].

Related: docs/memory/commerce/booking-staff-leaves-hunt.md, docs/memory/ui/booking-settings.md
