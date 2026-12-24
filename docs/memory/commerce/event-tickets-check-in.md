---
name: event-tickets-check-in
description: Event ticket check-in at the door (TK3): event_check_in.php, the pick, the camera through BarcodeDetector or the typed code, one conditional UPDATE, the answers, rights, name search, counts, undo
module: event_check_in
---

## Where is it?
- Root screen `event_check_in.php`, functions in `includes/fn/event_check_in.php`, script `assets/js/event_check_in.js` (no bundle). Every action is a POST to the same file answered in JSON (`request` = counts, search, scan, check_in, undo), with the session token compared by `hash_equals()`.
- No menu entry yet; `?pick=` keeps the choice.

## Who may use it?
- No new right (architect, message 6554). An event's ticket: role < 3, or `manage_calendars` and `validate_calendar_event_access()` on its event. A product's ticket: role < 3 or `manage_ecommerce` (`pg_check_in_allowed()`).
- Undo: role 2 (Manager) or above (`pg_check_in_may_undo()`).

## What is picked?
- `e-<event>-<recurrence_number>` for an event's date, `p-<product>` for a product's tickets (rows with no event). Series: `event-tickets-series.md`. Listed from the tickets sold (void left out); 500 dates at most, those sold last first (`pg_check_in_picks_groups_sql()`), then an event that ended over a day ago and a date no longer on the calendar drop off. Dates via `get_absolute_time()` (translated), site clock.

## How is a ticket checked in?
- The code (camera or typed) is hashed (`pg_event_ticket_code_hash()`) and looked up by `code_hash`; the door needs no key. The script takes the first twelve code letters in the QR text, alone or inside a link.
- A valid ticket: `UPDATE event_tickets SET state = 'used', used_at, used_by WHERE id = ? AND state = 'valid'`. Of two phones at once one changes the row; the other answers what the row then is (`pg_check_in_run()`): used, void, unknown (deleted meanwhile), or failed when the write failed.
- Undo: `SET state = 'valid', used_at = 0, used_by = 0 WHERE id = ? AND state = 'used'`; void stays void.

## Which answers are there?
- In order: unknown code, not allowed (no right on the ticket; nothing of it shown), void, another event or date (the event and date, a series ticket's first and last, or the product, `pg_check_in_product_label()`), used before (when and by whom), valid ("Valid ticket", the name and "ticket 2 of 4", the order number). `pg_check_in_answer()`, words in `pg_check_in_answer_text()`.
- Void says "It was returned." unless the order is `cancelled`.
- "Failed" (scan it again) only after a write that failed; never announced (#10754).
- The guest's name: the one the tickets page shows, `pg_event_ticket_guest_name()` on the unit's product form (`form_data.quantity_number` = the ticket's unit; `pg_check_in_names_from_forms()`), else the buyer's billing name.

## What else does the screen do?
- Counts "N of M checked in" for the pick: used against valid + used, read again every 15 s while the screen is on. A date that is over is listed last as "Ended" and says so (`pg_check_in_date_ended()`).
- "Find a guest" (2 characters or more): each word in the buyer's or the unit's form names (contact name fields, or `PG_EVENT_TICKET_GUEST_FIELD_PATTERN`), the phone in any writing, or the order number with or without "#"; 30 rows, void left out; a row checks in or, for who may, undoes (`pg_check_in_search_sql()`).
- A code typed while a scan is answered stays in the field, unsent. Answers after a pick change are dropped; an open search is read again after an answer or undo.
- The camera: `BarcodeDetector` with `qr_code`, rear camera, a frame every 250 ms, one showing read once (out of view for 2 s is a new one; again after 1 s on no answer or "failed"), several codes in view none read, stopped when the tab is hidden; without the reader (Firefox, iPhone) the code is typed.

- A request ends after 10 s without an answer; until then the card says "Checking…".

Test: `tests/event_check_in_test.php`; the script in `tests/event_check_in_door_test.php` (Node).

Related: docs/memory/commerce/event-tickets-model.md, docs/memory/commerce/event-tickets.md
