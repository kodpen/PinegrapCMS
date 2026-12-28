---
name: event-tickets-key-unreadable
description: The event tickets' key does not open with the site's key: when a new one is made, where the old one is kept and how it comes back, and what happens to the orders paid meanwhile
module: event_tickets
---

## When is an unreadable key replaced?
- Architect (2026-12-28): a shop that takes money and gives no ticket is the worse fault, and no ticket's salt or hash is touched, so the ruling of 2026-11-20 stands.
- By a backup restored without its key (`platform/restore-without-key-mends.md`), and by Tickets turned off, saved and turned on again. A plain save of Features makes none: the site's key may be wrong only for now.
- `pg_event_tickets_key_step()` decides (pure): stay, back or make. The write is one `pg_config_text_claim()` on the value read, never during completion.

## What happens to the old one?
- It is kept sealed in a row of its own first (`event_tickets_key_kept_<time>_<hash>`), never written over; if that fails nothing is replaced. A key reset seals the kept ones it can open again (`reseal.php`).
- `pg_event_tickets_key()` reads a kept one that opens when the current one does not, so an old `config.php` put back works at once; the next save of Features puts it back in its place.
- A ticket given under a key that opens no more still passes at the door by its hash, but its mailed link and page do not work. That holds for the tickets of the time between, too, once the old `config.php` is back.

## What about orders paid while there is no key?
- The completion makes none and writes `event_tickets_wait_<order id>`; the bell says so (`tickets_wait`, once a day).
- The general job's part `event_tickets_waiting` (`pg_event_tickets_waiting_run()`, 20 orders a run) makes and mails them once a key is there. The row's deletion lets one run send the mail. A cancelled order waits on, units a refund took are void.
- Tried on MySQL 8 (2026-12-28): two jobs at once gave one ticket and one mail.

Test: `tests/event_tickets_test.php`.
Related: docs/memory/commerce/event-tickets-key.md
