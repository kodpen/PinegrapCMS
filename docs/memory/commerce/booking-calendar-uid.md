---
name: booking-calendar-uid
description: The UID of a booking's .ics keeps the Hostname the booking was made under (config_text booking_uid_hosts, #17988); why a list and not one fixed domain; which other calendar files were checked
module: booking_messages
---

## Why does a booking's UID not follow the Hostname?
- A calendar matches an entry by `UID`. It was `booking-<id>@<Hostname of now>`: after a new Hostname a moved booking became a second entry and a cancelled one stayed (#17988).
- `pg_booking_uid_host($id)` gives the domain now: the Hostname the booking was made under.

## Where is that kept?
- `config_text` `booking_uid_hosts`, oldest first, one line each: `<booking id after which it counts> <host>`, e.g. `0 test.example.com` / `120 www.example.com`. No column on `bookings`.
- `pg_booking_uid_hosts()` compares it with `HOSTNAME_SETTING` and adds a line with the highest booking id when the Hostname changed. It runs on every pass of the general job (`pg_booking_reminders_run()`, reminders on or not) and before each file (mail attachment, `booking_manage.php`). The Settings save and the restore need no hook.
- Two requests at once: `pg_config_text_claim()`; the one that lost reads what the other wrote.

## Why not one domain for ever?
- A site copied from a backup carries `config_text`. With one fixed domain the copy's own new booking 13 and the first site's booking 13 had the same UID, and a calendar with both would overwrite one with the other.
- With the list a copy gives its own bookings its own Hostname, and the bookings it brought along keep theirs, which a real move needs.

## What about a site without a Hostname?
- Its files say `localhost`, and those bookings keep it once a Hostname is set. A Hostname cleared later adds nothing.

## What cannot be matched?
- A booking mailed under an address the site had left before this was recorded: that address is stored nowhere.

## Do other calendar files have the fault?
- Calendar event page and tickets: `pg_calendar_event_ics()`, UID is event id and creation time, no host.
- Workspace calendar address (`ws_ics_event()`): the UID has the host, but a subscribed calendar replaces all its entries at each read; it sends no single changes.
- Workspace tasks and plans written to Google or Outlook (`ws_calsync_event_id()`): ids come from the host; entries under the old ids are deleted and new ones written.
- Orders write no calendar file.

Test: `tests/booking_uid_host_test.php`.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/calendar-event-ics.md
