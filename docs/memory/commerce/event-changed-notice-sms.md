---
name: event-changed-notice-sms
description: "Notify the people who reserved" by text message: whose order has no e-mail address is texted about a moved, cancelled or put-back date; its words, its length, the list of those staff have to call
module: calendar_event_text
---

## Who is told by text that an event changed?
- Whoever holds a place through an order with no e-mail address to write to (`event-changed-notice.md` says which address counts) and with a phone number a text can go to. Before, such an order was only counted as "could not be told". Who has an address gets the e-mail and no text.
- Only while the site texts its order notices: one of Order received, Order shipped and Order delivered is on (Settings › Communication › SMS messages), SMS is set up, and the general job ran in the last fifteen minutes (`pg_calendar_event_texts_on()`). Without the job a text would expire in the queue while staff read "told". No setting and no column of its own.
- A counter sale's buyer too: the one text a till's number is used for (`counter-sale-buyer-phone.md`). Not a marketplace's order (`pg_sms_order_texted()`).
- One text a number, however many places, dates and orders; the number is compared with its country code, so "07911 …" and "+44 7911 …" are one person.

## Is a refusal asked for?
- No refusal of order texts is kept anywhere: a stop word writes a marketing refusal only (`platform/sms-incoming-stop-words.md`), and the order texts do not ask it. This is the same kind of message (kind `order`), about the reader's own reservation. If a refusal of order texts is ever kept, `pg_calendar_event_text_contact()` is the place to ask it.

## What does it say?
- The store, the event, its day, and one of: will not take place; has moved to (new time, and the new place when that changed too); its place has changed; takes place after all, with what each order holds now. After a move, a name changed in the same save is told too ("It is now called …"). No link and no refund.
- In the language of the newest order. Several changes are sentences of one text. At most three dates, a longer whole series as first to last (the verb stands after the dates, so a long list must not push it out). The text ends at the order texts' longest message (`pg_sms_message_max_length()`), whole sentences first, then "…".
- Queued with `pg_sms_enqueue()`, dropped after two days or when the event is over. No `reference`: an event moved, moved back and moved again within a week would be taken for a duplicate.
- Several events of one day closed at once are one sentence, the day before the list of events (`calendar-close-a-day.md`).

## What do staff read?
- How many were told by e-mail and how many by text, and under "could not be told" each person's name, phone number (a link that dials) and orders: on Edit Event's save and Delete, and a date's Remove and Unremove.
- The names and numbers only for a user who may open orders (role 0 to 2, or Commerce); anybody else reads the count (`pg_calendar_event_notice_show()`). The Site Log keeps counts alone.
- The API answers counts in `reserved_told` (`api/api-calendar-event-move.md`). A change card approved in the Workspace still tells nobody.

Tests: `tests/calendar_event_text_test.php`.

Related: docs/memory/commerce/event-changed-notice.md, docs/memory/commerce/event-date-back-notice.md, docs/memory/platform/sms-order-messages.md
