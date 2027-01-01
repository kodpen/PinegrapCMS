---
name: session-lock-light-requests
description: Why toolbar.php, session_state.php and consent_answer.php waited seconds: the session lock, held by a finished request through the performance monitor's insert; the fix (PR #17234)
module: seo
---

## Why does a light request take seconds?
- PHP's file session lets one request of a session run at a time: `session_start()` in `init.php` waits for the lock until the request holding it ends. A request doing 10 ms of work then takes as long as the other request of the same browser still running.
- Measured on a sandbox (PHP 8.3, FPM and nginx, PR #17234): `session_state.php`, `toolbar.php` and `consent_answer.php` answer in 10-30 ms alone and in 2.7 s beside a page of the same browser holding the session for 3 s. Releasing the session inside the light request does not shorten its own wait: the wait is in its `session_start()`.

## Which request held the lock after it had answered?
- Every measured request. `perf_monitor_shutdown()` (`includes/fn/seo.php`) finished the answer (`pg_finish_request()` now) and then wrote its `perf_stats` bucket (and 1 in 200 times swept), but PHP writes and unlocks the session only after all shutdown functions. The browser had the page, sent the next request, and that one waited for the monitor's insert.
- On the sandbox, with `perf_stats` held by another connection for 3 s: the first request answered in 8 ms, the next in 2.69 s. After the fix (PR #17234): 10 ms and 10 ms.

## What does the monitor do now?
- Its first call (it is registered first in `init.php`) only puts itself at the end of the shutdown queue (`pg_perf_shutdown_defer()`); on that last pass it closes an active session with `session_write_close()`, then finishes the response and writes. Other shutdown functions that touch `$_SESSION` (`pg_page_cache_drop_new_session()`) run before it, as before.
- A shutdown function registered after that point (during shutdown) that writes `$_SESSION` would lose the write. The same close-then-finish pattern is used by `pg_erp_auto_invoice_defer()`.
- Pinned by `tests/perf_monitor_session_test.php` (PR #17234).

## Which of the light requests open the session?
- `session_state.php`: reads the sign-in and the view key (which may write its nonce), then closes the session before answering.
- `toolbar.php`: opens it through `init.php` and `validate_user()`; left open, its request is short and the monitor now closes it before its database work.
- `consent_answer.php`: writes the session when marketing is refused (`pg_ad_click_ids_consent_changed()`), so it keeps the session to its end.
- `manifest.php` and `manifest_icon.php`: define `PG_NO_SESSION`, so they never wait for the lock; on the sandbox 14 ms alone and beside a slow page. Their slow hits in the problem reports are not the session; what they are (server queue, a cold disk) could not be seen on the sandbox and is watched in the next reports.

## What still makes them wait?
- A page of the same browser that is itself slow holds the session for its whole run, unless it closes it (panel polls: `ui/panel-background-polls.md`). Those pages were measured one by one (PRs #17289, #17298, #17295, #17302, #17300); what is left slow on Settings is `ui/settings-pane-cost.md` and `ui/settings-pane-later-parts.md`.
- `settings_pane.php` reads (a pane, the search index) close it before building (`settings-pane-session-release.md`).
- `page_view.php` (PR #17289): the page speed beacon alone opens no session now; the other beacons still wait (`visitors/page-view-beacon-session-wait.md`).
