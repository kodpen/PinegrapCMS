---
name: leave-bookings-other-ways
description: What /away, a holiday added in the settings, the API, a Pinegrap AI card and Edit User say when a leave or a switched-off account leaves bookings ahead
module: booking_settings, user_left_behind
---

## Who says that bookings fall on a leave or a day off?
- Every way that saves a plan item of kind `leave` or `holiday` with somebody there to read the answer; the item is saved as before. The sentence, the count and the rule of who is told are those of the calendar's notice ([[leave-names-bookings]]).
- `/away` (`/izin`): under "Leave written on the plan", seen by the writer alone, with the link "Open the bookings".
- Settings, the holidays card, adding a day off: a warning beside "The holiday was added", with the link.
- `POST /workspace/plan-items` and `/workspace/plan-items/{id}`: a sentence in `warnings`, in a dry run too.
- A plan item card of Pinegrap AI: a warning to the person who presses Apply. It is `told` in the writer's answer, not `notice`: a notice also goes into the channel's decision, which people without a right to the bookings read.
- A holiday calendar read from an address says nothing: nobody is there to read it.

## Who says that a switched-off account has bookings ahead?
- Edit User: the question before the save and the notice after it, "Bookings ahead with this person, which stay as they are: N." The notice carries the link "Open the bookings", the agenda's list from today on, narrowed to the person.
- `POST /users/{id}` with `disabled: true`: the same sentence in `warnings`, in a dry run too, only when the account was enabled until then.
- No other way switches an account off: the Users list has no such bulk action.

## Which key is told?
- In the API the owner must be allowed to see the bookings and the key must hold `bookings:read`; else `warnings` stays away and nothing hints at bookings (`api_bookings_ahead_told()`).

## Where is the code?
- `includes/workspace/leave_bookings.php`: `ws_leave_bookings_of()` takes an item saved or only checked, `ws_leave_bookings_saved()` reads a saved one, `ws_leave_bookings_html()` writes sentence and link.
- Tests: `tests/workspace_leave_bookings_test.php`, `tests/user_left_behind_test.php`.

Related: docs/memory/workspace/leave-names-bookings.md, docs/memory/commerce/booking-staff-leaves-hunt.md
