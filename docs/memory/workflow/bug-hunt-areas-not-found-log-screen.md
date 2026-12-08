---
name: bug-hunt-areas-not-found-log-screen
description: Bug hunt of the 404 log screen (view_not_found_log.php), 2026-12-08: a long pasted address found nothing, the Excel file glued the state note to the address and cut the referrer; what read clean
module: not_found_log
---

## What was the area?
- Given by a coordinator on 2026-12-08: the 404 Log screen itself, after the two hunts of `includes/fn/not_found_log.php` (`bug-hunt-areas-not-found-log.md`): counts and dates, the Referrer column, escaping of logged addresses, sort and the 1000-row limit, Clear Log and Delete, Create redirect and Edit, the role gate and the token.

## What did it fix? (tests/not_found_log_test.php)
- The search box took 191 characters and the screen cut the text to 191 before reading it as a name. A browser copies a Turkish address percent-encoded (`%C3%BC` per letter), so a pasted full address of some 60 letters lost the end, or was cut inside a `%XX` and stayed encoded: "No address in the log matches." for a logged address.
- Now `pg_not_found_log_search_input()` reads up to `PG_NOT_FOUND_LOG_SEARCH_INPUT_MAX` (2048) as typed, the box takes as much, and `pg_not_found_log_where()` cuts to 191 after reading the stored form.
- Export this view to Excel wrote the Address cell's text with its state beside it ("/eski-sayfa Short link", or the Recycle Bin sentence) and the Referrer cut at 90 characters with "…". The two cells now give the file the address alone (`PATH` and the name) and the whole referrer.

## What read clean?
- Escaping: the address is a short link name (`pg_short_link_name_fault()`: no `<`, `&` or quotes) and still goes through `h()` in the cell, `data-path`, Visit (`encode_url_path()`) and Create redirect; the referrer through `h()`; the confirm texts through `json_encode()`.
- The gate (managers and up, like the short link screens, the Pages menu and the panel search), Delete and Clear Log as POST with the token, landing on the filtered log; Clear Log empties the whole log as its question says.
- Sort codes only from `pg_list_state()`, the id as tie; the summary counts every filtered row, the 1000-row note; Who asked, search and sort keep each other.
- Create redirect and Edit come back through `send_to` (`pg_send_to_url()` refuses another host); the notice lands on the log (`pg_short_link_return_form()`).

## What was left, and why?
- Nothing new. The case twins and the dashboard card points of the earlier hunts stay as written there.
