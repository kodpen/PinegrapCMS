---
name: event-check-in-list
description: Ticket check-in lists who reserved the picked date (#19623): the filters All, Not checked in and Checked in, Load more, the row's Check in and Undo, the file, the link on Edit Event
module: event_check_in
---

## Where does the front desk see who reserved a date?
- On Ticket check-in (`event_check_in.php`), under the camera: the picked date's tickets are listed at once, without a search. Before, nobody was listed until a name was typed, so who was still missing was only a number (#19623).
- Edit Event links to it for the date that is open.

Related: docs/memory/commerce/event-tickets-check-in.md, docs/memory/commerce/event-tickets-series.md
