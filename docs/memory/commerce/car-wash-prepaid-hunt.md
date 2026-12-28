---
name: car-wash-prepaid-hunt
description: "Bug hunt of a car wash (2026-12-28, #22899): bookings by bay, prepaid cards, a coupon for every fifth wash, company fleets, the till; fixed, read clean, left"
---

## What was fixed? (#22899)
- A coupon for every fifth wash was earned with washes given back: the contact group rules "Number of orders", "Has bought" and "Last order" counted an order whose money went back whole ([[audiences-refunded-orders]]).
- A fleet with more than 50 bookings ahead did not see its nearest ones in My bookings: the list was the newest 50 by start, so next week's washes, the ones to move or cancel, fell out. `pg_booking_customer_rows()` reads every booking ahead and the newest 50 others.
- A deposit chosen as "Pay on arrival" and taken in cash was written into the till named for "Bank transfer" by the automatic receipts. "Payment on arrival" is an entry of its own ([[erp-auto-receipts]]).

## What was tried on a sandbox?
- Three bays with services in hours of their own and 1,000 bookings of one member: My bookings lists all, soonest first, in 0.02 s.
- A deposit paid on arrival with a till named for it (cash, front desk) and with none named (no receipt; the order's ERP card says which till is missing).

## What was read and is clean?
- The survey after a wash: once per booking, at most once in 30 days, taken back when the booking is cancelled, checked again when it is sent.
- A sold gift card is no income in Profit and loss until it is spent; its part never enters a till; the refund of a part paid by card or credit goes back there (`gift-card-store-credit-hunt.md`).
- The till's Cash Book: a till for each kind of money, a counter sale split over them.
- A cancelled or no-show booking is no visit in a contact group's rules.
- A service without a deposit asks no payment at booking.

## What was left?
- `booking-manage.md` still says "latest 50" of My bookings: #22864 changes the line beside it. Correct it once that has landed.
- The orders on account that only a return invoice took back count in the group rules: the order itself says nothing went back.
- An offer's "new customer" and "at most N per customer" count an order given back.

## What is no fault here, but not there?
- The number plate stands in the booking's notes, so the agenda's cells and its list do not show it.
- No prepaid package of washes, no gift card on a deposit, no statistics of bookings, no line added to a placed order.
- One invoice for a customer's month of orders: #20545. A bay closed for the day keeps its bookings and warns staff (`booking-room-closed-left.md`); the weather is #22708's.

Related: docs/memory/commerce/booking-manage.md, docs/memory/erp/erp-auto-receipts.md, docs/memory/core/audiences-refunded-orders.md
