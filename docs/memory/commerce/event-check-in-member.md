---
name: event-check-in-member
description: Ticket check-in finds a member by the whole member number: the card with the name, the membership's state and its end; several contacts of one number; what it never shows
---

## What does the door say to a member number?
- The guest search of `event_check_in.php` also reads the typed text as a member number (`pg_check_in_member_answer()`). The guests found stay first; the member's card stands under the list, whichever filter is on.
- The card holds the name, the state (Active, Ended) and the end: "Valid until", "No end date", or "Ended on" in the danger colour. Nothing else of the contact.
- It has no button and checks nobody in: a member's entry is a ticket.
