---
name: tyre-shop-season-hunt
description: Bug hunt of a tyre shop's change of season (2026-12-28): the quantity box and Default Quantity, a busy calendar cut at 500 bookings; what read clean, what was left
module: classic_catalog, booking_agenda
---

## What was walked?
- A sandbox shop with 300 tyres (width, height, rim, season, noise), a variant group by size, tyres sold in fours with a repeating offer, a set with rims, a recycling charge paid on the customer's behalf and tax inside the prices.
- A fitting that needs a lift and a mechanic, with a deposit: paid, moved, cancelled from the booking and from the order; about 60 bookings a day for a season; two buyers of the last four; returns, an exchange of size, the invoices, two corrections and the reports.

## What was fixed (#22664)?
- The calendars read the first 500 bookings of their window by start time: a shop with 60 a day lost the last days of the month grid, and Google / Outlook got past weeks in place of the coming ones. Up to 1,500 now, the nearest first: `../workspace/workspace-bookings.md`.
- The classic product page's quantity box always started with 1 and never with the product's Default Quantity: `cart-default-quantity.md`.

## What read clean?
- "205/55 R16", "205/55", "2055516", "205 55 16" find the same 30 tyres; "winter 205/55 r16" the 10 winter ones.
- Order, tax and offer sums; one damaged tyre returned, then the other three; the set returned; the differences shown for each of six sizes in an exchange.
- The second buyer of the last four is told by name that the tyre left the order, and the cart is empty.
- A deposit's order and its booking after a move, an order cancelled with or without the booking, and a booking cancelled alone: View Order and the receipt say the time and state of that moment.
- Four invoices equal their orders to the cent; two corrections (253.00 and 753.00) add up to the invoice of 1,006.00; the profit and VAT reports give the same sums, the charge on behalf outside sales.
- The bookings screen by week, day and list, the order and product lists with this data: under 0.1 s.

## What was left?
- The product does not have: a quantity step (only a minimum), a link between a fitting and tyres bought in another order (only a deposit ties a booking to an order), a search for "20555R16" written as one word (Search Keywords can hold it).
- A deposit paid after its time was lost still reads "Deposit awaiting refund" once staff moved the booking, until they confirm it: decided, `booking-deposit-refund-no-cancel.md`.
- The list view of a month prints every booking of it (969 rows, 1.4 MB).
- Not walked: pickup and a second stock place, the catalog's filters on a designed list, the calendar file of a moved fitting, My Tasks, the reminder mails and texts as sent, the summer storage reminder.

Tests: `tests/workspace_bookings_calendar_test.php`, `tests/order_form_default_quantity_test.php`.

Related: docs/memory/commerce/booking-rooms-hunt.md, docs/memory/commerce/order-exchange-hunt.md
