---
name: workspace-flows-leave-bookings
description: Leaving a flow by a booking (#22871): a run a booking started is about its person, which events of another booking of theirs end it and which do not, runs begun before
---

## Whose is a run a booking started?
- A booking keeps no contact id. `ws_flow_leave_booking_contacts()` (`flow_leave.php`) finds its person as the contact's own card does (`pg_contact_bookings_contact_ids()`): address and name, else the account, else phone and name. Two people who share an address stay two.
- The run's subject is that contact, else the booking. An e-mail box still takes the address from the booking.

## What was wrong?
- The run knew only its own booking, so "when a booking is done, wait 90 days, write; leave when a booking is made" wrote to a person who had booked again.

## Which event ends such a run?
- A new booking of the person, always.
- While the booking that started the run is open (made, confirmed, moved): a confirm, move, cancel or done of that booking alone (`ws_flow_leave_other_booking()`, pure). Who has two visits ahead and cancels one is still reminded of the other.
- Once it is done or cancelled: any event the rules name, of any booking of the person.

## What does not change?
- A run begun before keeps the booking as its subject, and a person without a contact has none to be found by.

Test: `tests/workspace_flow_leave_test.php`. Tried on a sandbox with two people on one address.

Related: docs/memory/workspace/workspace-flows-leave.md, docs/memory/core/contact-of-person.md
