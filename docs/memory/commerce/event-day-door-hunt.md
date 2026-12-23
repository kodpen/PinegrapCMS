---
name: event-day-door-hunt
description: Bug hunt of an event's day at its door (#19207): two phones, a lost connection, a guest without a code, a wrong check-in, the numbers and the survey
module: event_check_in
---

## What was the area?
- One evening at a hall's door with two helpers on phones, about 370 tickets on a sandbox: sold online, at the counter with no name, six in one order with two returned, a three-day series, another event's ticket. It follows `event-tickets-hunt-3.md`; an online talk is `online-talk-hunt.md`.

## What was fixed (#19207)?
- While a scan had no answer the last guest's "Valid ticket" stayed, and a dropped connection held every later scan for minutes. The card says "Checking…" at once and gives up after 10 seconds.
- A ticket held in view for over four seconds was read again: its guest, just let in, read "Already checked in"; undone in view, it was checked in again. One showing is read once.
- The tickets page shows every code of an order: whichever the camera met was used, and the friend who came later with it was refused. Several codes in view: none is read.
- "Find a guest" took one name field, or the order number without "#". Now the full name in either order, phone, "#1001"; more than 30 rows is said.
- On a phone the answer was drawn below the camera, off the screen. It stands above it, the whole card in its tone.
- A wrong check-in could be undone only while its answer was the last one. The guest's row has "Undo check-in" too.
- Undoing one ticket cancelled the buyer's waiting survey though the order's other tickets had come. `pg_check_in_survey_after_undo()` queues it for one of those.
- "N of M checked in" moved only with the phone's own scans: read every 15 seconds. A series' day that was over stood first and stayed chosen, so the next day's guests were refused: it comes last, marked "Ended", and the screen says to choose another date.

## What was clean?
- One code in four windows at once: one "Valid ticket", three "already checked in". Return of two of six: the two not checked in turn void, the count falls by two. A series ticket: once on each date. Past midnight the date stays the event's own.
- By reading: places given back and the waiting list (`event-tickets-waiting-list.md`), the API's counts.

## What was left?
- Leaving and coming in again has no function: the second entry reads "Already checked in" with the time.
- Safari on iPhone has no `BarcodeDetector`: only the typed code or the guest search works there.
- No panel link leads to the screen. No list of who did not come.
- A profile "after a reserved event" mails everyone who reserved; only the survey follows the check-in.

Related: docs/memory/commerce/event-tickets-check-in.md, docs/memory/commerce/event-tickets-hunt-3.md
