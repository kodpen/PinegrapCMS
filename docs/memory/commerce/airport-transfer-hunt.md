---
name: airport-transfer-hunt
description: Bug hunt of an airport transfer firm's four days (2026-12-28, #22980): rides booked from abroad, the return trip, a late flight, midnight, a clock change; the zone beside every time, read clean, left
module: bookings
---

## Which story does the hunt walk?
- Rides to and from the airport are booked on a phone in another country, with a flight number; the office gives each to a driver and a car, moves one, cancels one side of a return trip; the driver reads the day on a phone.

## What was fixed (#22980)?
- The booking text messages (confirmed, reminder, rescheduled, cancelled) gave a time without its zone, while the e-mail of the same booking named it. The built-in texts now write "09:00 – 10:00 (Europe/Istanbul)"; a text the site wrote may use `^^zone^^` and is not touched.
- The booking widget named the zone only over the free times. "We are keeping …", the closing words and the line over an open payment name it now (`whenText()` in `pg_booking.js`).
- "We no longer keep …" over a deposit whose hold ran out names it (`pg_booking_pay_line()`).
- Why: a visitor in New York reads "Sunday, March 14, 2027 09:00" as their own nine o'clock.

## What read clean?
- Zone named: the free times' status line, the manage page, the four e-mails, the order's line of the deposit; the agenda, New booking and Edit Booking say it in the heading. A ride on the day the customer's clocks change keeps the site's hour.
- A ride 53 minutes ahead (policy lead 30): booked, mail and text with the firm's contact in place of the online change, no late reminder.
- A ride of 23:30 – 00:30 stands on both days of the driver's agenda.
- The driver sees only their own rides, the phone number to call and the flight number in the notes. A hand-over to another driver, at the same or another time, keeps the car and is mailed.
- One of two rides cancelled leaves the other. A cancelled ride with a paid deposit keeps "Deposit paid" and its order; the refund is made on the order by hand.
- The reminder goes once, by e-mail and by text message.

## What was left?
- My Account's list of bookings names no zone, nor does the designer's sample of the kept time: #23001, as open PRs held both files.
- Decided, no fault: a ride that has started is not moved, so a late flight is moved before its start; two rides are two bookings, a return trip links nothing; the flight number is a line of the notes, not on the agenda.
- A mobile number typed without its country code is read by the site's country (`platform/sms-number-country.md`), so a foreign customer has to type `+`.

Tests: `tests/booking_messages_test.php`, `tests/booking_widget_test.php`, `tests/booking_deposit_pay_test.php`.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-repeated-hour.md, docs/memory/designer/booking-widget.md
