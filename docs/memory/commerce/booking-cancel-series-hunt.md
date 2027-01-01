---
name: booking-cancel-series-hunt
description: Bug hunt of what follows a cancelled or moved booking or series: the unpaid deposit order, the notes on the day, the door's entries of a moved series, events of one name
module: booking_cancel_order, booking_agenda_notes, event_checkins_moved, calendar_event_names
---

## What was the area?
- The unpaid deposit order that goes with its cancelled booking, the notes on the staff's day of bookings, the door's entries of a series whose days move, two events of one name where one is chosen; and their callers (Edit Booking, the customer's page, the agenda, Edit Event, the API, a card applied in the Workspace).

## What was fixed (#23917)?
- One event made a series: a guest let in before could never be checked in on a later date, the scan answered that it failed. A used ticket becomes the entry of its day.
- A series made one event of tonight: those already let in read "Valid ticket" and could come in twice. They are marked used.
- A series switched off and on again: tonight's entries were dropped. They go by the time they were made ([[event-tickets-series-moved]]).
- A deposit's payment written in the moment its booking is cancelled left the booking at "Deposit not paid" while the order was paid ([[booking-cancel-deposit-order]]).

## What read clean, on a sandbox?
- Edit Booking: the switch on, off, and the line for an order with other goods and for one paid in part by gift card; the notices, the log, the pill "Booking cancelled" in Orders.
- The customer's page before and after the cancel, with an order that goes and one that stays; the e-mail names the cancelled order.
- The customer and the staff cancelling at once: one cancel, one message, one order cancel. A payment recorded at the same instant as a cancel: the order stays paid.
- The notes on the day: 40 lines, a word of 200 letters, HTML and line breaks, at 1440 and 390 px, light and dark; read only for the bookings the person's agenda lists.
- A series moved a week earlier and back: every entry with its day.

## What read clean, by reading?
- The API's and the Workspace card's cancel (both through `pg_booking_changed()`) and their moves of an event; the erasure of a person.
- `calendar_event_names.php`: same hour, same day, two calendars, all-day events.
- A ticket moved to another date: refused once checked in, on any date of a series.

## What was left?
- A day that left the series on a move is lost for its entries, as [[event-tickets-series-moved]] says.
- A note of many very short lines is shown to 600 letters, however many lines that is.

Related: [[booking-cancel-deposit-order]], [[event-tickets-series-moved]], [[calendar-event-names]], [[booking-deposits-hunt]]
