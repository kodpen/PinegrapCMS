---
name: bug-hunt-areas-event-tickets
description: Second bug hunt of event tickets (2026-12-02, #12927): the switch, tickets on payment, mail, key, the door, an event's tickets, the API; five faults fixed, what read clean
module: event_tickets, event_check_in, event_tickets_page
---

## What was the area?
- Event tickets, the second hunt after `bug-hunt-event-tickets.md`: the product's "Gives tickets" switch, tickets made when an order is paid, the ticket mail and its codes, the tickets' own key, check-in at the door (`event_check_in.php`), an event's tickets and `GET /calendars/events/{id}/tickets` with `ticket.checked_in`. PR #12927.

## What was fixed?
- Duplicate on a product marked "Gives tickets" made a copy without the mark: the copy sold places that gave no ticket. `pg_product_copy_extra_sql()` copies `gives_tickets` (only '1' is a mark), for Duplicate and the bulk copy.
- The tickets mail said "Your order #… holds 1 tickets." and the tickets page "1 tickets": both take a `{suffix:1}` now.
- A ticket a refunded return voided said "its order was cancelled" on the tickets page and at the door while the order stood. Now "it was returned" unless the order's status is `cancelled` (the page reads `orders.status`, the door `order_status` in `PG_CHECK_IN_TICKET_COLUMNS`).
- The door's answer line left "· ·" when the guest had no name, and its `trim(…, ' ·')` cut bytes, so a name ending in Greek η or Cyrillic з broke the JSON ("No answer came"). `pg_check_in_detail_join()` joins the non-empty parts.
- After Undo check-in the pill still said "Checked in" or "Used" over "Check-in undone.": it turns gray, "Not checked in".

## What was read clean?
- Codes: 60 bits, only the hash stored, normalising O/I/L; the link token by HMAC and `hash_equals()`; the key made once by a claim and never during completion.
- Completion: one row per unit by `INSERT IGNORE`, the mail only for tickets made; cancel, restore and a refunded return each one conditional UPDATE.
- The door: token on every POST, rights per ticket, the conditional UPDATE and the row read again, series entries per date, undo only for role 2 and above.
- API: named columns only, counts before the state filter, the cursor on the id, limit 1 to 250 by the schema.
- Screens on a sandbox at 1440 and 390 px, light and dark: the product's "Event Tickets" section, check-in (pick, used, valid, another event with no buyer name, undo, name search, product pick), `tickets.php` with one ticket, three, and a returned one; no PHP notice or console error.

## What was left?
- A series ticket keeps `state` valid when entered, so the API's `state=used` filter finds none of a series' entries (by `event-tickets-series.md`); a decision, not changed.
- The product CSV export and import carry no `gives_tickets` (outside the area).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-event-tickets.md, docs/memory/commerce/event-tickets.md
