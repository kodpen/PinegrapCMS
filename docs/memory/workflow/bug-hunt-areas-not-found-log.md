---
name: bug-hunt-areas-not-found-log
description: Second bug hunt of the 404 log (includes/fn/not_found_log.php), 2026-12-05: two faults fixed (live page with a / in its name, slash variant of a file), what read clean, what was left and why
module: not_found_log
---

## What was the area?
- Given by a coordinator on 2026-12-05 after the first hunt that day (#13553, the broken wildcard): recording a 404, grouping and counting the addresses, the list read back, the sweep and row cap, Create redirect. Start files `platform/not-found-log.md`, `platform/not-found-log-screen.md`.

## What did it fix? (tests/not_found_log_test.php)
- A form item view or calendar event view page may have a `/` in its own name (`pg_page_form_clean_name()` refuses it only for catalog pages). `/docs/form-view?r=bad` answers 404 for the record, and the log stored `docs/form-view` with "A page answers now": a live page's address counted as missing. `pg_not_found_log_decide()` now leaves out a live page's own name too; `pg_not_found_log_asks_named()` says when the page lookup runs.
- `/handbook.pdf/` while the file `handbook.pdf` answers was logged as `handbook.pdf` with "A file answers now", and no short link can take a file's name, so the row rose for 90 days with nothing to do. `pg_not_found_log_page_named()` asks the files after the pages, as the slash variant of a page was already left out.

## What read clean?
- Everything #13553 listed under "Read clean" was read again: the stored name, referrer, prefetch, AI fetchers, the UPDATE-then-INSERT write (bind order and the stale reset), cap and sweep, page SQL and cursor, the search WHERE, answers and their chunks, the pattern pass against `pg_short_link_not_found()`, Create redirect against `check_name_availability()` and `add_short_link.php`.
- Page names with a `/` elsewhere: the answers' page lookup reads the full name, the unread-segment 404 under such a page is still logged.

## What was left, and why?
- Case twins: `/Eski-Urun` and `/eski-urun` are two rows (the key is `sha1` of the name as asked), while the router and a short link treat them as one. Counts split; one redirect fixes both rows. A shared key needs the collation key at write time (a query per 404) and a choice of which spelling to show: a design question, not a hunt fix.
- The dashboard's 404 card shows no state and no Redirect for a row a binned short link holds, as it does for a language directory row (tested as "nothing to offer"); the log screen explains both.
- A live exact short link and a file of the same name: the router serves the file first, the log row says "Short link". The save checks keep the two from coexisting.
