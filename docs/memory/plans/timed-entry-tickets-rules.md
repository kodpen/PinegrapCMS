---
name: timed-entry-tickets-rules
description: Plan timed-entry-tickets, the rules every step keeps: an event's kinds and the shared count, tickets, a moved date, the door's day, a closed day, staff's reservation, the report
---
## How do kinds share an event's places?
- One function answers an event's kinds: the rows of `calendar_event_products` in their order, or, with none, the event's own product taking one place. Nothing else reads `calendar_events.product_id`, which stays the first kind and is kept in step.
- The count stays where it is, one per date. A piece takes its kind's places (a family ticket 4, a child in arms 0); a reservation is refused when its places pass what is left, by the conditional UPDATE of today, once for the whole order.
- A piece that takes no place is sold only beside a piece of the same date that takes one.
- One ticket a piece: it names its kind and how many people it admits. The door counts people, the report pieces.
- Places back on a cancel, a refund or a return, and the waiting list's mail, count places. A date is "full" for a kind when fewer places are left than one piece takes.
- A kind with a most per date is refused past it when the order is written (no lock is held across a payment) and reads "Full" while the others sell; a cancel frees it. A date whose sale has closed reads "Closed", never "Full"; the closing binds the site, the storefront API and the waiting list, not staff.
- A product may be a kind of several events; deleting it or switching it off takes it off the form and leaves sold tickets valid.

## How is a date moved?
- By staff with the event's right: to another date of the same event, or of another event that sells the same kind, at the price paid. No money moves.
- The new date's places are taken before the old ones are given back, in one transaction; refused when the new date lacks them.
- Tickets keep their codes; a ticket already checked in is not moved. The buyer gets one mail with the new day and hour; the old date's waiting list is told as on a cancel. The order's log names both dates.

## What does the door's day do?
- "Today, all entries" passes a ticket of any date that begins today, among the events this member of staff may check in. The answer names the entry's hour and says "early" or "late" outside it; it never refuses for the hour.
- The day's count is people in against people sold, by entry.
- A member number answers the name, the membership's state and its end, and nothing else of the account. It checks nobody in: a member's entry is a ticket.

## How is a day closed?
- "Close this day" removes the day's dates of the ticked events as "Remove" does, in slices, and mails each buyer once for all their entries of the day. Refunds stay staff's work; the result lists the orders.

## What may staff reserve?
- Create Order takes a kind with one of the event's dates that has places; the places are taken when the order is saved, paid or not, and return when it is cancelled.
- An unpaid order's reservation line may be made smaller; the places return at once. A paid one goes by a refund.

## What does every step keep?
- Hours in the site's time zone and the language's clock; the week's first day by the language; no country's rule anywhere.
- Each step's API fields and MCP tools are listed in TT9; a step that adds a field staff can set makes sure the API can read it.
- "Visitors by kind": a month, a row a kind, pieces sold, people checked in, refunded; by event; CSV.
