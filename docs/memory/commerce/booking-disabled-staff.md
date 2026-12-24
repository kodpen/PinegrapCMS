---
name: booking-disabled-staff
description: A disabled panel account takes no new bookings: widget staff query, New booking, external API, manage move; a booking already made can still be cancelled
module: widgets_booking, booking_agenda
---

## Who is offered for a new booking?
- A `booking_staff` row switched on whose user exists and is not disabled (`user.user_disabled_at` = 0). A member who left the business is switched off on the user screen ("Account enabled" off) and leaves every new-booking path at once, with no change on Settings › Bookings; that screen names the state and offers Remove (`ui/booking-settings-gone-staff.md`).

## Where is it checked?
- The booking widget: `pg_booking_widget_data()` adds `pg_user_enabled_sql('user')` to its staff query. The same list feeds the meeting link screens and the manage page's move engine (`pg_booking_manage_engine()`).
- Bookings › New booking (`edit_booking.php`) and the external API's create and free-times calls (`api_bookings_offered_staff()`) go through `pg_booking_offered_staff($staff, $scope)` (pure): `enabled` and `account_enabled`, then the viewer's scope.
- `pg_booking_agenda_staff()` reads `user_disabled_at` (when the column exists) and gives each member `account_enabled` via `pg_booking_agenda_account_enabled()` (pure; a deleted user is not enabled). The agenda, filters and existing bookings still show the member by name.
- The meeting link refuses the member on its own: [[booking-link-code]].

## What happens to a booking already made with that member?
- The customer can still cancel it on the manage page: cancel does not need the engine. The move engine finds no member, so the move is hidden, as for a member switched off for bookings.
- The shop hands it over: Edit Booking shows "<name> no longer takes bookings. Hand this booking over." with the button "Move or hand over" ([[booking-move]]). Such a member is never a target, so their booking does not move in time alone.

## Which PR?
- PR #15217 fixed issue #15171 (the widget kept `booking_staff.enabled = 1 AND user.user_id IS NOT NULL` only, so a disabled member's days were still offered and filled). Tests: `tests/booking_disabled_staff_test.php`.
