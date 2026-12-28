---
name: tennis-club-year-hunt
description: Bug hunt of a tennis club's year (2026-12-28): courts by the hour, a called-off hour, memberships, the bar, the month's money; no product change; what read clean, what was left
module: booking_manage, booking_deposits, booking_resources, local_order
---

## Which story does the hunt walk?
- One club as its office, its trainer, a member and a guest: six courts by the hour (services without a staff member, the courts as their resources, two of them out of use in winter), an evening price, memberships, a trainer, the bar.
- Each feature was hunted alone before; this hunt read the seams between them. No product code changed.

## What was tried and is right?
- Two price levels as services sharing the courts: member, evening and guest hours take the four open courts in turn; the winter-closed courts are never given. Six visitors at once at 17:00: four got a court, two were refused.
- 17:00 and then 18:00, over the hour the evening price begins: two bookings, each with its own price.
- A paid guest hour: order, invoice, the order cancelled with "Also cancel the booking", the hour free again, return invoice, refund marked done. The order, the ERP account and My Invoices all end at 0.
- A bar sale to a member with Collect later: the same sum on the order, the invoice, the member's ERP balance and My Invoices. The order's `user_id` is the operator, the buyer is the contact (`counter-sale-order-history.md`).
- My bookings names the court and offers change and cancel; the public booking page and the member's pages have no sideways scroll at 390 px.

## What was read, not walked again?
- Clock change on a booked evening (`bookings-clock-change-hunt.md`), a room closed over bookings (`booking-rooms-hunt.md`), a trainer's days off (`booking-staff-leaves-hunt.md`), the waiting list and a called-off event (`yoga-studio-hunt.md`, `dance-school-hunt.md`), dues paid late and leaving (`membership-one-year-hunt.md`, `association-dues-hunt.md`).

## What was left?
- A booking cancelled before its deposit is paid leaves the deposit order open for payment and for an invoice: #22845, needs a decision.
- A cancel of a booking with a paid deposit in Edit Booking says nothing about money owed back; the refund is by hand on purpose (`booking-deposits.md`).
- The contact card's booking list does not name the court.

## What does the product not have?
- A fixed weekly hour as one booking, a package of lessons counted down, a waiting list for a booked hour, a number of bookings one person may hold, a member's price on a service, weekly hours of a room, one button that calls off all outdoor hours of a day. None of these is a fault.

Related: docs/memory/commerce/booking-without-staff.md, docs/memory/commerce/booking-deposit-given-back.md, docs/memory/commerce/booking-rooms-hunt.md
