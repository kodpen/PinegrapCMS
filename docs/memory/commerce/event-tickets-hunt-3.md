---
name: event-tickets-hunt-3
description: Third bug hunt of event tickets and check-in (2026-12-18, #16179): six faults of the door screen fixed, what read clean on a sandbox with real orders, what was left
module: event_tickets, event_check_in, event_tickets_page
---

## What was the area?
- Event tickets after #10754 and #12927 (`event-tickets-hunt.md`): tickets made on completion, the line cap, places on cancel, restore and refund, the waiting list's mail, `tickets.php` and its .ics, `event_check_in.php` and its script, the API's tickets. PR #16179.

## What was fixed?
- A series ticket scanned at another event was named by its date 0 ("Yoga, Dec 10" while the series ran to January, or a date removed from the calendar). Now its series' first and last date (`pg_check_in_ticket_for_dates()`).
- After a new pick, the camera ignored the ticket it had just read for four seconds: `choose()` forgets the last code.
- A scan, a name search or the counts answered after the pick changed drew the old pick's answer and "N of M checked in" under the new one: each answer is dropped unless its pick is still chosen.
- An open name search kept "Check in" on a ticket just scanned and "Checked in" on one just undone: the list is read again after every answer and undo (`refreshSearch()`).
- Undoing a series ticket's entry on one date cancelled the survey its entry on another date had queued (one survey waits per ticket). `pg_check_in_undo_cancels_survey()`: only when no entry is left.
- After "No answer came" or "could not be checked in", both asking for another scan, the camera waited four seconds: one second now.

## What read clean?
- On a sandbox with three orders (an event's 3 tickets, a weekly series' 2, a product's 2): codes typed in lower case and with spaces, valid, used (when, by whom), other event, product ticket, series entry per date, counts, search by a Turkish name, undo, the pick list (past series dates left out, sorted by start).
- Cancel voids the tickets and gives the places back; restore makes them valid and takes the places again; a full date's waiting list is mailed on cancel, a series' on date 0.
- `tickets.php`: series card with first and last date, .ics with one VEVENT and UID per date, the throttle, the token check. Account section, privacy export, API counts and series entries by reading.
- The screen at 390 px light and 1440 px dark: no PHP notice, no console error.

## What was left?
- `PG_EVENT_TICKETS_LINE_CAP` (100 a line) is not enforced at the cart: a line of 150 places gets 100 tickets (decided, as gift cards).
- An order cancelled after its tickets were checked in still gives its places back.

Related: docs/memory/commerce/event-tickets-hunt.md, docs/memory/commerce/event-tickets-check-in.md, docs/memory/workflow/bug-hunt.md
