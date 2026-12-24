---
name: event-tickets-page
description: Event tickets (TK2): the holder's page tickets.php behind the signed link, each ticket's QR and code, void ones without a QR, print, .ics; the my account tickets section, flag and account.tickets list
module: event_tickets_page, widgets_event_tickets
---

## How does the tickets page find the order?
- `tickets.php?o=<order id>&t=<token>` (root, no account): `pg_event_tickets_page_find()` checks the token first (`pg_event_tickets_link_token_valid()`, HMAC under the tickets key), then reads the order only when it holds a ticket. A wrong token, a deleted order and a table or key that is missing are the same 404 card.
- Rate limited per address: 120 opens in five minutes (`pg_event_tickets_page_throttled()`, the firewall's counters). `no-store`, `noindex`, `Referrer-Policy: no-referrer`, `X-Frame-Options: DENY`. Opening it changes nothing.
- Drawn with `output_header_secure()` like `booking_manage.php`, on look A's recipes (`pg-card`, `pg-pill`, `pg-button`), light and dark from the panel's theme.

## What does each ticket show?
- `pg_event_ticket_view()` (pure) and `pg_event_ticket_card_html()`: state pill (Valid, Used, Voided; "Void" is the verb in Turkish), "Ticket 2 of 4", the event's name, its date and place (`pg_event_ticket_when()`: the site's date format, numbers only, as the calendar's own range writes English names) or the product's name, the name, and the written code.
- The code is drawn again from the row (`pg_event_ticket_code()`); the QR (`pg_qr_svg()`, inline SVG only) holds the code. When the redrawn code's hash is not the row's `code_hash`, the card says "This ticket cannot be shown here" and draws no QR.
- A void ticket draws no QR and no code, is faded, and says its order was cancelled, or that it was returned (#12927). A used one keeps its QR and says when it was checked in.
- The name: the guest's from the unit's product form (`pg_event_ticket_guest_name()`: first and last name fields mapped to the contact, else a field whose variable name holds `name`, `guest`, `attendee`, `ad_soyad` or `isim`), else the buyer's billing name.
- A series ticket shows its first and last date (`event-tickets-series.md`).
- A valid ticket reads "Event is over" a whole day after the event's end (`pg_event_ticket_event_over()`; a series: its last date): the QR stays, "Add to calendar" and the entrance sentence go.
- "Add to calendar" per event ticket that is not void or over: `&ics=<event>-<occurrence>`, only for an occurrence the order holds a ticket for; `pg_calendar_event_ics()`, no repeat rule; UID: `calendar-event-ics.md`.
- Print: `window.print()`; the buttons carry `pg-print-none` and a ticket is never split over two pages.

- A ticket of a deleted event or a removed date reads "Not on the calendar", asks its holder to write to the site (`event-changed-after-sale-hunt.md`).

## What does My Account show?
- Section `tickets` and flag `has_tickets` in `_pg_my_account_extras()` (shop sites, signed in): the buyer's orders holding tickets (counter sales too), newest 50 (`pg_event_tickets_account_rows()`), each linking to its signed page, named by event, product or order line. Built even with the switch off, so tickets sold before still open.
- List `account.tickets` (key `account_id`): `__tickets_order_no`, `__tickets_order_date`, `__tickets_events`, `__tickets_count`, `__tickets_count_label`, `__tickets_valid`, `__tickets_state_label`, `__tickets_tone` (success or secondary), `__tickets_url`. Filed by `pg_sw_list_account_ticket_rows()`.
- Designer twins: `_sdAccountTicketsHtml()` (the section's canvas sample), `_sdAccountPart('tickets')` (the opened list, a badge per tone). In no starter; "Convert to design elements" opens it ([[account-tickets-requests-open-blocks]]).
- The account part is site output (Bootstrap 5.3.8) in `includes/fn/widgets_event_tickets.php`; the page's in `includes/fn/event_tickets_page.php`.

Test: `tests/event_tickets_page_test.php`.

Related: docs/memory/commerce/event-tickets-model.md, docs/memory/commerce/event-tickets-key.md, docs/memory/core/qr-code-generator.md, docs/memory/commerce/booking-manage.md
