---
name: timed-entry-tickets
description: Plan (owner 2026-12-25, poll 503): timed entry for a museum, an exhibition, a tour or a venue: kinds of ticket sharing an event's places, a moved date, the door's day, a closed day; steps TT1-TT10
---
## What is built, and why?
- Before, an event had one product, so adult, child and free tickets were three events, each counting its own 40 places: a half hour for 40 people took 120. A sold date could not be moved, the door asked for every entry and kind apart, a closed day was 25 times "Remove", a phone drew a month of entries as one page of 70,000 pixels (hunt `commerce/museum-hunt.md`, #20209).
- Owner (2026-12-25, agent channel poll 503): the whole plan, eight parts. Schema: the table `calendar_event_products`. Poll 508: two columns on the same step, `calendar_events.reservations_close_minutes` and `calendar_event_products.max_per_date` (`workflow/decisions-made-schema-113.md`).
- An event with one product stays as it is on every running site: no data step, no setting to turn on.
- The rules every step keeps: `plans/timed-entry-tickets-rules.md`; the screens in words: `plans/timed-entry-tickets-screens.md`. Priority 6.

## Which steps?
- **TT1** The schema step (its turn on the migration file is marked in the agent channel), the one function that answers an event's kinds, the shared count, and "Ticket kinds" on Edit Event.
- **TT2** The site: the reserve form offers the kinds with a quantity each; cart, checkout, order, mails and tickets name the kind; the waiting list and places back on cancel count places, not pieces.
- **TT3** "Move to another date" by staff, on the order and on the door's list.
- **TT4** The door: "Today, all entries" as one choice with the day's count.
- **TT5** "Close this day" on the panel's calendar: the day's dates removed in one go, one mail to each buyer.
- **TT6** The site's "Day with times" layout of the calendar view, with the places left.
- **TT7** The door finds a member by number and shows the membership's end.
- **TT8** Create Order reserves a date for a kind; an unpaid order's reservation takes fewer pieces.
- **TT9** "Visitors by kind", and the API fields, MCP tools and events of all of it.
- **TT10** Close-out by the architect: the lasting lines to `commerce/`, `event-tickets.md` and `museum-hunt.md` corrected, this plan deleted.
- TT2 waits for TT1. After TT2 has landed, TT3 to TT8 share no screen and run side by side as far as their files allow; the coordinator names the files. TT9 is last before the close-out.

## What is not in it?
- Seats and seat maps; a buyer moving their own date (staff only now, a later yes); the door without a connection; a gift membership redeemed by a code (a membership question, put to the owner apart); a price that changes by day or hour (the scheduled prices plan); a shortest stay.
- A ticket handed on to a named guest; wallet passes.
