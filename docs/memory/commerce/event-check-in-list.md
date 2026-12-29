---
name: event-check-in-list
description: Ticket check-in lists who reserved the picked date (#19623): the filters All, Not checked in and Checked in, Load more, the row's Check in and Undo, the file, the link on Edit Event
module: event_check_in, event_check_in_list
---

## Where does the front desk see who reserved a date?
- On Ticket check-in (`event_check_in.php`), under the camera: the picked date's tickets are listed at once, 50 at a time, with All, Not checked in, Checked in and a search inside the filter (PR #19756). Before, nobody was listed until a name was typed, so who was still missing was only a number (#19623).
- Edit Event's "Guests and check-in" links to it: `?pick=e-<event>-<n>` for the open date, `?event=<id>` for a series, which picks its next date. It may be a date the picker leaves out (ended long ago, or never sold).
- "Today, all entries" lists the whole day: `event-check-in-day.md`.
- Same rights as the scan, for the list and its file. No schema change.

## What does the search find?
- Each word in the buyer's or the unit's form names, the phone in any writing (the buyer's, or a form field named for one: `PG_CHECK_IN_PHONE_FIELD_PATTERN`), or the order number with or without "#" (`pg_check_in_search_where()`), from 2 characters.
- A whole member number finds the member too, on a card of its own under the list: `event-check-in-member.md`.

## How do its pages work?
- A page starts after the last ticket drawn (last name, first name, order line, unit), never at a row number: guests checked in at another door leave "Not checked in", and an OFFSET would step over as many who are still outside. 3,100 tickets: about 90 ms a page.
- The list is read again with the refresh button; a second door's check-in shows then.

## What does a row do?
- Check in, scan and Undo check-in redraw the row where it stands, also under a filter it no longer fits, and "2 of 4 checked in" on the reservation's other rows. A second press on a guest already in says "Already checked in", when and by whom. A double tap is one press.
- The text lines are `.pg-text-2`, not `.pg-list-row-text`: that one is cut after two lines, and on a phone the name of who let the guest in was cut off. The button is 45 px high for a thumb.
- Where the event sells several kinds, the row, the scan's answer and the file's last column "Kind of ticket" name it (`pg_check_in_with_kinds()`, #22678). Before, a pitch and the levy beside it both read "ticket 1 of 2".
- Undo: role 2 (Manager) or above.
- "Move to another date" while nobody of the reservation came: `event-ticket-move.md`.

## What does it say for the unusual guest?
- Cancelled order or returned ticket: not a line of the list and in no filter; a search under All finds it as "Voided" with the reason, and no button.
- Ticket passed on: the guest's name, with "Booked by" the buyer.
- Waiting list, and places reserved without a ticket (before tickets were turned on): a line above the list says how many.
- A date taken off the calendar: its guests are listed, no button, and the server refuses a scan or check-in (`pg_check_in_pick_closed()`, 409). The guests can still be seen, to be told.
- A series ticket: in or not on the picked date. Times are the site's, with the zone named, whatever the helper's own zone.

## What does the file hold?
- Download CSV and Export to Excel (`guests.csv`): every page of the filter and search shown, read 500 tickets at a time; no phone and no e-mail; a whole day's file begins with "Entry time". Printing the page prints the rows loaded, without the camera and the buttons (`.pg-print-none`).

## What was left?
- A reservation of many places is checked in ticket by ticket; there is no "check in all".

Tests: `tests/event_check_in_list_test.php`, `tests/event_check_in_door_test.php`.

Related: docs/memory/commerce/event-tickets-check-in.md, docs/memory/commerce/event-tickets-series.md, docs/memory/platform/list-excel-export.md
