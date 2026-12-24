---
name: sports-studio-two-months-hunt
description: Bug hunt of a small sports studio's two months: weekly classes with places, a trial class, a monthly membership, a trainer who is ill, a class that moves, a closed day, the month's end
---

## What was followed?
- One story on the Gym template: two trainers, weekly classes with a limited number of places, a visitor who books a trial class, a monthly membership, a full class with one place given back, a week without a trainer, a class whose hour changes in the middle of the term, a member who pauses, one whose card is refused, one who leaves, a public holiday, the figures at the month's end.
- Read from the visitor's phone, the trainer's limited account and the owner's panel, with the mails that went out.

## What was fixed (PR #19328)?
- Unremove put a date back and said only that: those told by e-mail that it would not take place stayed away. It names those who had reserved it (`pg_calendar_event_returned_text()`) and, since #19598, can tell them by e-mail (`commerce/event-date-back-notice.md`).
- Edit Event opened from the event's page on the site (`send_to`) went back there without the words about those who reserved (told, waiting, could not be told). With such words it goes to the Calendars screen, which shows them (`pg_calendar_event_saved_return()`).
- The dashboard's Calendars card linked a published event for a user who may not publish; Edit Event refuses them. The card shows the event without a link.
- A user who may not publish events read only "created successfully" for an event that is not on the site. The notice says who has to publish it, after a duplicate too (`pg_calendar_event_draft_text()`).

## What read clean?
- A full date: "no places" message, no Reserve button. A series moved by an hour with the switch on: each holder gets "Before" and "Now". Tickets mail, check-in's list for the trainer, the order's screen in the panel, unpublishing counted from the last date.

## What was left?
- Nothing open: the order page and the receipt of a designed site name the reserved event, its day and hour since #20209 (`museum-hunt.md`).
- What the product does not have: a counted pass of ten classes; a list in the panel of who reserved an event (the order screens and check-in name them); attendance read after a date is over (check-in's list drops it a day later); income by class when classes share one product.

Tests: `tests/calendar_event_told_test.php`, `tests/dashboard_calendars_card_test.php`.
