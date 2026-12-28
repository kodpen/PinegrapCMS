---
name: theatre-season-hunt
description: Bug hunt of a theatre's season (2026-12-25, #20494): performances, Friends, gift tickets, a school paying by transfer, an evening moved and one cancelled, the door, the month's end
module: event_tickets, calendar_event_notice, stock_notify
---

## What was walked?
- A site of the Theatre template on a sandbox (Ireland, euro, francs as second currency, Turkish as second language), as visitor (guest, member, phone), box office, door and bookkeeper.
- Each price band of a performance is an event of its own with one product; a weekly event with separate places keeps them per date.

## What was fixed?
- The mail of a freed place linked to the home page: it opens the event's page on its date (`pg_stock_notify_event_page_name()`, `pg_stock_notify_event_url()`; [[event-tickets-waiting-list-requests]]). Test: `tests/event_waiting_list_test.php`.
- The Theatre template's My Account did not show the member's tickets, so a lost mail left no way back to them: "My Tickets" stands above "My Orders", only with tickets (version 2.2.9). Test: `tests/design_template_theatre_account_test.php`.

## What was opened as an issue?
- #20508: a part of a paid order of tickets cannot be given back; `add_return.php` offers only lines with a delivery, View Order only Cancel Order when no payment service took the money.
- #20509: the check-in screen, its guest list and CSV do not mark an order awaiting payment.

## What read clean?
- A guest's four tickets of two kinds on a phone, in francs; the Friends' ten percent; a gift card paid by transfer, mailed after Payment Received and spent on tickets.
- A full date's "Tell me when a place frees"; a cancelled order gives its places back and mails the waiting people and the buyer.
- An event moved with tickets sold: the mail's Before and Now, the tickets page, the door's list on the new day, the count of people told. One date removed: the question before it, the "Will not take place" mail, the tickets page and the event page.
- A school's six tickets by transfer: "Awaiting payment", Payment Received and its mail.
- The event page, cart, checkout, order page, receipt and ticket mail in Turkish. "Cumartesi, 9 Ocak 2027" is the pattern of [[date-language-pattern]].

## What was left?
- The other templates that sell tickets have no "My Tickets" on My Account (museum, zoo, planetarium, events, music, coworking, brewery, sportsclub, skiresort); the block is in the designer's palette.
- No report says what each performance brought in: [[two-day-conference-hunt]] names it.
- A change of the currency reloads the page and loses a quantity typed but not saved.
- The template sells undated tickets to be exchanged at the box office, and its receipt says so also for a ticket of a dated event.
- Not walked: a card payment, the template's school group request form, a ticket's code read by a camera (see [[event-day-door-hunt]]). What a cancelled gift card order owes: `shop-walks-left-untried-hunt.md`.

Related: docs/memory/commerce/event-tickets.md, docs/memory/commerce/museum-hunt.md, docs/memory/workflow/bug-hunt.md
