---
name: recording-studio-hunt
description: Bug hunt over a recording studio let by the hour (2026-12-28, #23092): nights, technicians, bought hours, a shared bill, a mix by link; three fixed, what held, what is missing
---

## Which story was walked?
- On a sandbox with the ERP (Europe/Berlin, USD and EUR): two rooms, three technicians, three microphones, sessions 22:00 to 03:00 over a year's end and over the night the clocks change, a session handed to a colleague, twenty hours bought and used in uneven pieces, four payers, a held deposit, a mix handed over by a link, the figures by room and technician.

## What was fixed?
- A leave or special hours on one of a night session's two days: only the start day was read, so a leave on Saturday said nothing of a Friday 22:00 to 03:00 session, and special hours could warn of one they left alone (`workspace/leave-names-bookings.md`).
- A sound or a video behind a share link: no part of it was sent, so Safari played nothing and winding forward went back to the start; a broken download began again (`platform/get-file-byte-ranges.md`).
- The quantity of a By product row in Profit and loss (API, MCP, the assistant): 11.500000000000002 hours (`erp/erp-profit-report-rows.md`).

## What held on the calendar?
- A third session finds no room, a busy technician is refused, microphones run out, the session of the short night is five hours long; the message, the .ics file and the room's day (both days) are right.
- The hand-over on the day, half an hour before the start: the colleague takes it, the room and the microphone stay, a busy colleague is refused, handing it back works.
- Every other reader of a booking's time: the calendar, the dashboard card, a removed or left technician, a room taken out of use and the contact card go by the end, so a session under way counts.

## What held on the money?
- 20 hours less 7.5 % with 20 % tax in three receipts; 10.5 hours given back leaves the account in credit by the right sum; parts of 1.5, 3, 5 and 0.333 hours add up to the invoice to the cent.
- A receipt of another account or another currency is refused with its reason. A EUR invoice paid in two parts at other rates has the right exchange difference. A held deposit is set against an invoice whole or in part, and the invoice cannot be cancelled while it has payments.
- Aging, VAT, profit and the dashboard give the same figures.

## What is missing, and so no fault?
- A session made longer; two microphones of one pool for one service; hours bought ahead that a booking uses up; one invoice split among several accounts; a gift card on a booking's deposit; hours summed by room (the assistant lists the bookings, a session counts in the month it starts); an approval tied to one version of a file.
- What is left after a deposit is worked out by hand.

## What was not tried?
- Safari itself, a real mail or text message, a payment, the assistant's own answer (no model service was called). The gift card and the approval page were only read.

Related: docs/memory/commerce/booking-staff-leaves-hunt.md, docs/memory/commerce/bookings-clock-change-hunt.md, docs/memory/workspace/share-links-hunt.md
