---
name: dog-boarding-hunt
description: Bug hunt of a dog boarding house over the holidays (2026-12-28, #22790): nights sold as event dates, a dog's form used again, a stay over New Year, one ended early, the waiting list
module: return_tickets, withdrawal_receipt
---

## Which story does the hunt walk?
- 24 kennels in three sizes from the first enquiry to the pick-up, on a sandbox (Istanbul time, Turkish and English, US dollar), as owner of the dogs (guest, member, phone, a browser in New York) and as the desk.

## Which ways does Pinegrap offer it?
- A night as a daily calendar event with limited places: "First dog" takes one place, "Second dog" none and costs less. It carries the dog's form, the waiting list, moves, returns and the door's list. This way was walked most.
- A booking service with the kennels as rooms: the trial day, day care, grooming. One booking is at most a day long, so a stay of nights is not one booking.
- A product with a form where the quantity is the nights: the calendar knows nothing of it.

## What was fixed? (#22790)
One seam four times: several dates of one product in one order read as equal lines, so nobody could tell which night was meant. Each names its event date now.
- A return, its e-mails and the ERP refund by lines ([[order-returns-without-delivery]]).
- The buyer's printed order summary, and the online withdrawal with its receipt and panel screens ([[order-event-names-day]]).
- The return an assistant proposes and its card ([[assistant-chain-return-open-label]]).
- Test: `tests/return_event_date_test.php`.

## What was opened as an issue?
- #22818: an ERP invoice made from an order writes the nights without their dates; what an official document's line says is to be decided.

## What read clean?
- Walked: free kennels and a full house, the deposit of a booking paid from another time zone, Payment Received; four nights with two dogs over New Year ($240, eight tickets, the year right on each); Reorder a year later with the form's answers; the agenda and the door's list at 390 px; one night given back, its place opened, the waiting owner told; a return of an unpaid order refused.
- Run from the command line: a night moved to another date takes a place there and opens the old one; the second dog's line, which takes no place, moves alone.
- Read only: reminders before an event and after its move, "Fewer pieces", the reminders and mails of bookings, the order's lines on their way to an invoice.

## What was left?
- The customer's own return form lists only lines with a delivery, so a night is given back by staff or by the withdrawal page.
- A refused withdrawal names the product without the night (`withdrawals.php`, held by other open work at the time).
- `read_record` of an order gives the assistant its lines without the date; `can_now.return` beside them has it.
- Not walked: the holiday price by an offer, a stay prolonged when the house is full, the day-care card beside nights, food sold at the desk, a daily photo, the month's income. No e-mail left the sandbox: their texts were read from the functions that write them.
- Offers know the day of the order, not the night that is bought: a missing feature, no fault.

Related: docs/memory/commerce/event-tickets.md, docs/memory/commerce/event-ticket-kinds.md, docs/memory/designer/small-hotel-hunt.md, docs/memory/workflow/bug-hunt.md
