---
name: test-copy-of-live-site-hunt
description: A backup of a live site restored at another address (test copy) - what the copy holds back by itself (file store, people's calendars), how it knows, and what it still sends.
module: site_outside
---

## What does a copy hold back by itself?

- What the site keeps outside itself and would delete there: the object store of the files, and the "Workspace tasks" and plans calendars in people's Google and Outlook accounts.
- Symptom before: the copy's daily sweep deleted from the live site's store every file uploaded after the backup (no row in the copy's database names them), a file replaced on the copy went over the live one, and the calendar writer deleted the live site's events (their ids are made from the address) or, with Stop writing, the calendar.

## How does it know?

- config_text `outside_site` holds the address these belong to (`includes/fn/site_outside.php`). The first question on a site records its own address.
- A restored database brings the live site's record with it, so at another address `pg_outside_waits()` is true and the writers stop, without any work of the installer.
- A new Hostname saved in General with one of them in use keeps the old address there; with none in use the record is emptied and nothing is asked.
- Site Settings > General > Site address shows the warning and "The site moved here" (`pg_outside_take()`). A moved site presses it; a copy leaves it. Setting the old Hostname again also ends the wait.
- Reading goes on: files in the store open, and "Bring back" to the disk works.

## What does it not see?

- A backup of a site whose database holds no record yet (made by an earlier version): the copy puts its own address on record at its first run. The installer knows the old address and could record it (`pg_outside_moved()`).
- A copy made by hand (files and database) that keeps the live Hostname: nothing tells the two apart.

## What must a new writer do?

- Code that deletes or overwrites, in an outside service, things known only by the site's own database or address, returns early on `pg_outside_waits()` and says `pg_outside_other_site()` on its screen. Add its use to `pg_outside_used()`.

## What does a copy still do?

- Everything else the scheduled task does: queued e-mail, SMS, WhatsApp, push, reminders, digests, webhooks, marketplaces, Merchant feed, recurring payments, e-documents, IYS, reading mailboxes, the cloud copy of the backup. Maintenance mode holds only marketing sends. There is no general switch that holds outgoing work.
- Nothing keeps a copy out of search engines: robots.txt and the canonical address follow the new Hostname and allow it.

Tests: `tests/site_outside_test.php`, `tests/workspace_calendar_sync_test.php`.
