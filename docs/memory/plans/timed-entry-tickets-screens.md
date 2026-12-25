---
name: timed-entry-tickets-screens
description: Plan timed-entry-tickets, how each screen is put together: Ticket kinds on Edit Event, the reserve form, moving a date, the door's day, Close this day, Day with times, Create Order, the report
---
## Edit Event (TT1)
- Under "Product" a card "Ticket kinds": a table with a row a kind (product select, "Places per piece" and "Most per date" number boxes, a handle to sort, "Remove"), and "Add kind". With one row the card reads as today's single product. A line under the table says how many places a date has and that all kinds share them. Beside the reservation switches a row "Bookings close": a number box with minutes, hours or days "before the start", empty for as before.

## The reserve form on the site (TT2)
- Where the form had one quantity box it lists the kinds: name, price, a stepper each, and under them the places left. A kind that no longer fits reads "Full" with the waiting list's link. One "Reserve" button for all.
- Cart, checkout, the order page and the mails name "kind × pieces" under the event, day and hour.

## Moving a date (TT3)
- "Move to another date" on the reservation line of View Order and on a row of the door's list opens a modal: the kind and pieces read-only, a date picker of the dates with enough places, each with its places left, a tick "Tell the buyer by e-mail" (on), "Move".

## The door (TT4, TT7)
- The date select's first choice is "Today, all entries". Under the scan box a strip of the day's entries as small counters (hour, in / sold); the answer card names kind, people admitted and the entry's hour.
- The search box takes a member number as it takes a name; a member's answer is a card of its own with name, state and end date, the end in the danger colour when it is before today.

## Close this day (TT5)
- On the panel's calendar a day's menu gets "Close this day": a modal with the day's events ticked, the number of buyers, the text of the mail in the buyers' languages as a preview, "Close the day". The result lists the orders with a link each.

## Day with times on the site (TT6)
- A layout of the calendar view widget: a strip of seven days to swipe, the picked day's entries as rows (hour, title, "12 left" or "Full"), a row opening the reserve form. One day is loaded at a time; a full entry is shown, never hidden. On a wide screen the strip stands beside the rows.

## Create Order (TT8)
- Adding a product that is an event's kind asks for the event's date in the line (a select of the dates with places left). View Order's unpaid reservation line gets "Fewer pieces".

## The report (TT9)
- "Visitors by kind" under the calendar's reports: a month picker, an event filter, the table, "Export".
- Every screen is copied from the Design examples screen and keeps `ui/screen-composition-rules.md`.
