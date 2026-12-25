---
name: veterinary-clinic-hunt
description: Bug hunt of a veterinary clinic (2026-12-25): own fields in the booking form, a record per animal, the yearly reminder, a no-show and a walk-in; fixed, clean, left
module: widgets_booking, bookings
---

## What was followed?
- One story on the Veterinary template on a sandbox, a site in the Netherlands (euro, Europe/Amsterdam): two vets, one of whom operates, hours that differ by day; an owner of two animals on a phone of 390 px in Los Angeles time; the desk's morning; the animals' records; the yearly reminder; the deposit and the counter.

## What was fixed (#20381)?
- A field the clinic adds to the booking form was asked and lost: `booking-widget-confirm.md`.
- A no-show kept its time: two hours of an operation nobody came to could be given to no walk-in, and the site did not offer them (`commerce/bookings-model.md`).
- A visit booked online stood nowhere in the owner's account; My Appointments even said there was none. My Account of the template lists it now.

## What read clean?
- Two bookings one after the other in one session; the zone named with the times; a service only one vet gives goes straight to the days.
- The appointment form sent twice, a photo with each: two records, one contact, each owner sees their own; a record the desk types in for an owner is in that owner's list with its date.
- The customer card with visits ahead and past; a vet's own agenda on a phone.
- A daily flow over a Data table (date is today and 30 days, state is not "died") finds the two animals due and leaves out the one that died.
- A deposit paid on arrival: request, order, Payment Received confirms the visit. A visit and a tin of food in one cart at the counter.

## What does the product not have?
- An e-mail to the owner of each row or record a flow finds: the e-mail box writes to a typed address or to the person of the run's own record, so a reminder by a date in an animal's record reaches the desk (a task), not the owner. A contact group by the last visit (`commerce/booking-group-rules.md`) reaches the owner once and names no animal.
- Two animals in one booking; a file with a booking; a start "now" for a walk-in; the notes on the agenda; the price and the rest to pay on Edit Booking; visits and income by staff member and service.
- Rooms: `plans/booking-resources.md`.

## What was left?
- The other templates that place the booking widget (all but Bike Shop) do not list online bookings in My Account either.
- Not walked: a card payment, a sent e-mail or text, the monthly food subscription's renewal, the invoice's print.

Tests: `tests/veterinary_clinic_hunt_test.php`.

Related: docs/memory/designer/design-template-veterinary.md, docs/memory/commerce/practice-two-months-hunt.md
