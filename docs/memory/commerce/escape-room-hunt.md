---
name: escape-room-hunt
description: Bug hunt of an escape room's autumn (2026-12-25): rooms booked by the hour, a deposit, a voucher, a school's invoice, a broken room, a consent form; fixed, read clean, left
---

## What was followed?
- One story on a sandbox (Ireland, EUR, the Photography template): four rooms of 60 minutes with 30 minutes to reset, two game masters, visitors on a phone of 390 px in New York's zone.
- Neither Playground nor Events carries a booking widget; Photography does.

## How does such a shop set it up today?
- A room is a staff member (one booking per staff member and time); the reset is the service's time after; a size of group is a service of its own.
- A dearer weekend is a second staff member per room with weekend hours and dearer services. Hours past midnight are two ranges, one on each day.
- The class in four rooms is four bookings written by staff; its invoice is made by hand.

## What was fixed (#20585)?
- The order of a deposit or a form's fee read "opted in" to mailings though nobody was asked (`core/opt-in-not-asked.md`).
- Cancelling the deposit's order with its booking left the guest without a word of the game, and staff did not learn it, on a site with a mail profile for the confirmation alone (`booking-deposit-given-back.md`).

## What read clean?
- Free times, the hold with its reset, the deposit paid on arrival, its receipt, Payment Received, the confirmation mails with day, time and zone; a game at 12:00 AM is dated right.
- The clock change in Dublin: the repeated hour gives both times, the lost hour none.
- Staff: New booking, Done, No-show, the times offered by Move, day, week and list at 1440 and 390 px, a game master's own view.
- The abandoned order mail passes over a deposit left half way: its order has no `order_date`.

## What was left?
- Not in the product: a price by the size of the group or the day, a code for weekdays only, one booking of several rooms (four confirmations go to the class), how full each room was, what each game master did. A game master who is not the room is named nowhere on a booking.
- A group that grows to another service: the booking is cancelled and written again; Move keeps the service.
- A reminder needs a mail profile of its own: the template brings the confirmation's alone.
- Payment Received was missed on a site installed the same day; its limit is #20495's.
- Read in the notes of other hunts only, not walked here: the voucher on a dearer room, the consent form with a signature, a leaderboard as a results list, the bell for staff days off, the invoice, a card payment, SMS, the review request.

Test: `tests/escape_room_hunt_test.php`, `tests/custom_form_payment_test.php`.

Related: docs/memory/commerce/bookings-model.md, docs/memory/commerce/booking-visitor-hunt.md, docs/memory/commerce/booking-untold-customer.md, docs/memory/commerce/driving-school-hunt.md, docs/memory/commerce/city-run-hunt.md
