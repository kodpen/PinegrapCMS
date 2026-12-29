---
name: workspace-flows-booking-wait-moved
description: A Wait box that counts from a booking's start or end, read by Read a record, moves with the booking, earlier or later (#22582): what is moved, what is left, why no second start or template
module: booking_flow_wait
---

## What went wrong?
- A flow of the template "Booking reminder" waited until a day before the old day. A booking moved to an earlier day was over by then, so nobody was reminded.

## What happens now?
- `pg_booking_changed()` calls `pg_booking_flow_waits_follow()` (`includes/fn/booking_flow_wait.php`) after every move: the shop's, the customer's own, the API's, an assistant's card. Whether the customer is told of the move does not matter.
- It takes the open runs in which a Read a record box read this booking (`"record_id"` in the kept result; the run's own `subject_type` is the guest's contact when there is one) and in them each waiting Wait box in until mode whose date is `{{node.<box>.start}}` or `.end` of that box.
- The new moment is worked out as for a fresh wait (`ws_flow_delay_until_date()`: before or after, time of day). Passed already: the wait ends at the next run of the scheduled task, or the run ends where the box says so ("If the moment has passed").
- The start and end the Read a record box keeps become the new ones, so a text after the wait that prints them says the time that was waited for. The box waits once and goes on: the template's arrow back is not needed for a move it sees.
- A run made from the template before is helped too: the engine moves the wait, not the drawing.

## Is the guest reminded twice?
- No: the run has one wait, which is moved and never doubled. A wait that ended meanwhile is left alone (the write holds on its `wait_key`), and a run that has reminded is over: a booking moved after its reminder gets none from it.

## What is left as it was?
- A new moment more than 90 days ahead: the box keeps its old moment, and the template then waits again or fails with its reason.
- A wait on the start's own value (`{{trigger.start_at}}`): that is what the event said, and the texts beside it print it.
- A wait for a length of time, a written date, and a box in a run about another record.

## Why not a second template?
- One started by `booking.rescheduled` would have to be found and switched on, and beside the first it reminds twice when a booking moves to a later day.
- A calendar event's reservations work the same way (`pg_calendar_event_flow_runs_follow()`, [[workspace-flows-delay-after]]).

Test: `tests/booking_flow_wait_test.php`.
