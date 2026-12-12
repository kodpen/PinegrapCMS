---
name: visitor-push-wake
description: Visitor notifications' read when the worker wakes (#13752): a row on its way read as unread, the claim that gives two wakes two messages, counts of a dropped or stopped subscription
module: site_push
---

## Which rows does a wake read besides pushed ones?
- Before a group of pushes goes, the sender stamps its rows' `sent_at` (`pg_site_push_flight_query()`, status stays 0, waiting). `pg_site_push_waiting_query()` takes a waiting row stamped within `PG_SITE_PUSH_FLIGHT` (60 s) as unread.
- An accepted answer keeps a row the worker already read (`pg_site_push_sent_query()`); a failed one leaves it read and counts it as sent (`pg_site_push_retry_query()` changes only a waiting row).
- A failed push (`pg_site_push_retry_query()`) and a 429 (`pg_site_push_grounded_query()`) clear the stamp of a row still waiting: no push of it is on its way, so a wake brought by another message never shows it in that message's place (bug hunt 2026-12-12, `visitor-push-hunt.md`).
- Why (#13752): the push service may deliver the push, and the worker ask, before the sender has written the answer (it waits for the whole group, then marks the rows one by one). The read found no pushed row and the visitor got the fixed notice instead of the news.

## How do two wakes at once each get their own message?
- `pg_site_push_read_claim()`: a row is shown only once this read has marked it read (`pg_site_push_read_claim_query()`: only a pushed or on-its-way row changes). A lost claim runs the query again, up to `PG_SITE_PUSH_READ_TRIES` (3); a row read within the re-read window is shown as it is.
- Why (#13752): two pushes delivered together wake the worker twice at once; both reads found the newest row before either marked it, so both showed it and the older message was lost.

## How is a removed subscription counted?
- `pg_site_push_subscription_drop($id, $message_id)` (gone, or refused for good) and a Stop (`pg_site_push_subscription_remove()`) first count it as ended (`removed_count`) on every other message still waiting for it (`pg_site_push_drop_counts_query()`); the message whose push answered counts it itself.
- Why (#13752): the rows were deleted uncounted, so on the sent list a message's delivered, failed and ended no longer added up to its subscribers.

## How is it tested?
- `tests/site_push_wake_test.php`, on in-memory SQLite when pdo_sqlite is there.

Related: docs/memory/platform/visitor-push-rules.md, docs/memory/platform/visitor-push-sender.md
