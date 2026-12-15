---
name: search-index-panel-request
description: How update_search_index.php tells a background run from a web request, guards a web request (POST with the form token, #5819) and closes the session before drawing pages (#5817)
---

## Which run is a background run?
- As in every other job script: `pg_cron_is_background_run()` (the command line, or `PG_CRON_DISPATCH` from the general job), kept in `$search_index_web` at the top. Every other request is a web run: it passes the manager and token checks below, takes the panel window's 20 s budget and the catalogue's lock length, and gets the continue form.
- The Host header is not read for this.

## Which panel request may start an index run?
- A web request must be a POST carrying the session's form token (`pg_search_index_web_request_valid()`, pure); a GET or a missing token gets the session-expired error (#5819: a cross-site link started a crawl in a manager's session). The general job opened in a browser (`job.php`, which checks the manager itself) dispatches it as a background run, without either.

## Why does a run not hold the manager's session?
- After reading the user id and the token it calls `session_write_close()` and empties `$_SESSION` before the role check and any render (#5817: `unset($_SESSION)` kept the session lock, so every other panel request of that session waited the whole 20 s step). Closing writes the session unchanged; the manager stays signed in.


Test: `tests/search_index_web_request_test.php` (`test_search_index_background_run_like_other_jobs`).
