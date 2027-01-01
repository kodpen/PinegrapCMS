---
name: event-tickets-waiting-list-requests
description: The event waiting list's request (who may ask, the line, the answers) and the mail when a place frees (pg_stock_notify_event_freed(), claim, queue)
module: stock_notify
---

## Who may ask, and how?
- Only with `pg_stock_notify_event_on()`: tickets on, calendars on, the 11.0.248 columns there.
- `pg_stock_notify_event_state()`: `full` (`pg_event_date_full()`, product sellable), `closed` ("Bookings close" has passed, `event-ticket-kinds.md`), `open`, `none` (no reservations, product gone or off, ended, product out of stock: that is the product's notice).
- The line, `pg_stock_notify_event_line()`: under the legacy event page's no-spots message, and as the designed page's `reserve_form` on a full date: "Tell me when a place frees", an address, "Tell me".
- It posts `waiting_list=1` to `reserve_calendar_event.php` after its page checks, before the cart: `pg_stock_notify_throttled()`, then `pg_stock_notify_event_request()`; the answer in the `reserve_calendar_event` liveform.
- Leaving the list: [[back-in-stock-withdraw]].
- Answers: `added`, `already` (address or account waits for that date), `limit` (`PG_STOCK_NOTIFY_PENDING_LIMIT` across products and dates), `open`, `closed`, `event`, `email`, `unavailable`.

## When does the mail go?
- `pg_stock_notify_event_freed()` after a cancel gave places back and when Edit Event raises Remaining Spots above what was stored or changes the ticket kinds or "Bookings close", or switches the limit off (`edit_calendar_event.php`). Not from the API or the Workspace.
- When a cancelled date is put back (`update_calendar_event_exception.php`): places freed while it was gone told nobody, and its requests stayed silent until some other place freed (#23344).
- `pg_stock_notify_event_send()` reads the date again (must be `open`, and still take place: `pg_calendar_event_date_gone_now()`; a date removed from the series mails nobody and its requests wait on, #18559), then per waiting row: `pg_stock_notify_claim()` (conditional UPDATE) and only then the mail, so two frees at once mail once. Queued while the mail job runs (500), else 10 in the request.
- Mail only: event, the date as the event page words it, first and last day on the site's clock (`pg_stock_notify_event_when()`; before, the clock of whoever freed the place); no place held.
- Its link, "View the event" (#20494; before, the home page): `pg_stock_notify_event_page_name()` takes the first designed page whose calendar event widget holds the event, else the first legacy event page that does; never one in the Recycle Bin or behind a folder that is not public, guest or registration. Shared places open the series' last date. No such page: "Visit the site".

Related: docs/memory/commerce/event-tickets-waiting-list.md
