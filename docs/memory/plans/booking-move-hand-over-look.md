---
name: booking-move-hand-over-look
description: How the "Move or hand over" step of Edit Booking is put together (plan booking-move-hand-over, BM1): the button, the choices as on New booking, the mail's tick, the answers
---

## Where is it opened?
- Edit Booking (`edit_booking.php`) of a requested or confirmed booking that has not started: a button "Move or hand over" in the form's action row beside the status controls, drawn as the screen's other second actions are (`ui/screen-composition-rules.md`). No other booking shows it.
- A booking whose member no longer takes bookings shows a notice above the form: "<name> no longer takes bookings. Hand this booking over." with the same button.

## How is the step put together?
- The same page in a step of its own, built as "New booking" is: GET choices, no script needed, every part copied from the Design examples screen.
- On top one line of facts that does not change: the service, the customer, the time now, the member now.
- "Staff member": a select of the members who give the service and take bookings, the current one first and marked "(now)". For a viewer who sees only their own bookings it is plain text.
- "Day": the date field of New booking. Then that member's free times of the day as the buttons New booking draws; the booking's own time is not among them unless the member changed. An empty day says what New booking says.
- Under the times a checkbox "Tell the customer", ticked, with the help line "Sends the moved-booking e-mail and text."
- The primary button "Move" works once a time is picked; "Cancel" goes back to Edit Booking.

## What does it answer?
- Done: back on Edit Booking with the notice "The booking was moved." and the new member and time in the form.
- "This time has just been taken." and the agenda's stale-save message stay on the step, the choices kept.

## What is opened on a sandbox?
- A move in time, a hand-over, both at once; a booking of a member whose account is off; a role-3 member on their own booking; 1440 and 390 px, dark; the mail read in the outbox with the tick on, none with it off.

Related: docs/memory/plans/booking-move-hand-over.md, docs/memory/ui/booking-agenda.md
