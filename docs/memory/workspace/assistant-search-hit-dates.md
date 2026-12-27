---
name: assistant-search-hit-dates
description: The date and the order search_records tells of what it finds (files, orders, invoices, quotes), so an assistant does not open each record to learn when it is from
---

## Which hits carry a date?
- Those of a list sorted by a date that their line (`about`) does not name: a file `at`, an order `placed`, an invoice, a sales quote and an incoming e-invoice `issued`, a cart quote `made` (`ws_ai_search_date_columns()`, `includes/workspace/ai_search_dates.php`). One query more a search, for at most ten rows, after they were resolved for the reader.
- Submissions, bookings, events, plan items, delivery notes and receipts name their date in `about` already. Contacts and offers are sorted by id and get the order alone.
- With `all` kinds at once, or where a typed word puts better matches first, neither date nor order is told.

## What does a file's date mean?
- `files.timestamp` is the time it was added, and moves when the file is written over, moved or changed. The answer says so: "newest first; at: when it was added or last changed".

## What does `order` say?
- In a few words how the list is sorted (`ws_ai_search_order()`): "newest first", "by name" for pages. `tests/workspace_ai_search_dates_test.php` lays it against the sorts of `ws_record_kinds()`.

## Does the Site API answer it too?
- No: `GET /workspace/records` runs the same search and answers as before.

## Why was it added?
- #21912 (PR #21913): "the last five files" opened 13 files one by one and cost 204,000 tokens.

Related: docs/memory/workspace/workspace-ai-search-shop-records.md, docs/memory/workspace/assistant-record-last-changed.md
