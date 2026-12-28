---
name: booking-move-hunt
description: Bug hunt of a booking that staff move or hand to a colleague (2026-12-28), from the panel, the API, MCP and an assistant's card: what it fixed, read clean and left
module: booking_move
---

## What was the area?
- "Move or hand over" on Edit Booking, `POST /bookings/{id}/move`, its MCP tool and the assistant's card: the new time, the colleague, what the customer reads, the reminders, the calendars, the events and the reports after it.

## What did it fix? (#22572)
- Two moves before the mail went out sent the customer the same mail twice: the older waiting one is taken back ([[booking-messages-taken-back]]).
- A booking moved to another day after its walk-in number was given could not take a number again ([[walk-in-queue-arrivals]]).
- `{{node.<box>.status}}` after Read a record gave the box's status, not the record's, so the flow templates for a booking reminder and an open quote never sent (`workspace/workspace-flows-record-get-box.md`).
- The booking reminder template reminded nobody of a booking moved to a later day (`workspace/workspace-flows-template-events.md`).
- A hand-over took the meeting address away from the customer without a word ([[booking-manage-meeting-address]]).

## What read clean?
- The write: both members' locks, the overlap check without the own row, the status, start and member it was read with; two moves in one second leave one.
- Day off, leave, holiday, break, preparation time, past times, the clock change, a colleague who gives no such service or is gone; deposit, form answers and number kept.
- The site's own reminder after a move, the .ics that replaces the old entry, the manage link, waiting texts taken back, connected calendars (read live), one webhook a move, the API's dry run, the card checked again when it is applied.
- Reports, feedback and commissions read the booking as it stands.

## What was left?
- A booking moved to an earlier day still gets no reminder from the flow template (#22582).
- The moved mail and text name the new time only: a waiting mail is written from the booking as it is at the send and the row keeps no old time. Same for the flow start booking.rescheduled, which offers no `previous_*` value though the webhook has them.
- A move inside the customer's cancel limit leaves them unable to cancel online; no rule is written for it.
- The colleagues of a staff-to-staff move are not told by the bell (`booking-tells-staff.md`).
- Series, visit packages and a waiting list do not exist for bookings.
- Which person, room or device may be taken, the repeat rule and timed tickets: other open work at the time, not looked at.

Related: docs/memory/commerce/booking-move.md, docs/memory/api/api-booking-move.md, docs/memory/workspace/assistant-booking-move.md
