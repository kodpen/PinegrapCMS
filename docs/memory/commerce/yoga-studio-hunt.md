---
name: yoga-studio-hunt
description: Bug hunt of a yoga studio's week (2026-12-24): classes of twelve places, a removed date, the waiting list, a monthly membership, a free first class, a French customer; what it fixed, read clean, left
module: widgets_order_told, mail
---

## What was followed?
- One story on a sandbox: a studio in Canada (English and French, Canadian dollars, 14.975 % tax added on top), weekly classes sold through a product as calendar events with separate places, tickets on. An appointment service takes one person a time, so a group class is a calendar event.
- Real orders by offline payment, the mails read from a mail sink, the pages at 1,440 and 390 px.

## What was fixed (PR #20219)?
- A designed order page and its receipt e-mail did not say which class, day and hour was reserved (#19348). `pg_order_view_told_events()` gives the name, the day and hour and the place of each reserved date; they stand in the block above the order when the layout names neither `^^__item_event_name^^` nor `^^__item_event_date^^`. Sites already built get it with no change to their layout.
- The text part of an e-mail glued a block to the words before it ("Monthly membershipMember ID: …"): `core/mail-text-part.md`.
- A French customer read the ticket of a removed date, the membership line of a receipt and the refusal of an ended membership in English: 15 such texts added in French, German and Spanish. The notice of a moved or cancelled date had the same fault and was filled in by #20084.

## What read clean?
- A room taken by another class, two carts at the last place, a full date's dot and waiting list line, the freed place's mail after a cancel, tax on two places.
- A removed date: its holders told, the ticket says so, its reminder cancelled, the reminder of the other date sent. A series moved to another room: one mail a person with every date.
- Thirty days bought on the 1st last through a month of 31: the last day counts, and the renewal is charged the day after.
- The studio's hours are shown to a visitor abroad as they are, in the studio's zone.

## What was left?
- What the product does not have: a counted card of ten classes; a class refused after the member's last day; a teacher or a room for one date of a series; a class date sold at the counter; income and places by class; a group rule on classes attended.
- The subject and plain text of a "Calendar Event Reserved" profile are not translated (`core/translation-automatic-mails.md`); a page as its body is.

Tests: `tests/order_told_events_test.php`, `tests/mail_html_to_text_test.php`.

Related: docs/memory/commerce/sports-studio-two-months-hunt.md, docs/memory/commerce/event-tickets.md
