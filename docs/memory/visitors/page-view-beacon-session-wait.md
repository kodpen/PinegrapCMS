---
name: page-view-beacon-session-wait
description: Why page_view.php had slow hits (PR #17289): beacons waited for the session lock behind the next page; the speed beacon alone opens no session now; what still waits
---

## Why was page_view.php slow in the problem reports?
- 82 of 513 hits at 1 s or more on three sites, longest 15.6 s, while its own work is short: on a sandbox (PHP 8.3, MariaDB) a page-view beacon and a speed beacon answer in 8-15 ms alone.
- The time is the session lock (`platform/session-lock-light-requests.md`). Beside a request of the same browser holding the session for 3 s, both beacons answered in 2.82 s: the wait is in `session_start()` in `init.php`, before the script runs.
- The speed beacon (`vp`, `pg_vitals.min.js`) is sent on `visibilitychange` hidden or `pagehide`, so when a visitor follows a link it leaves together with the request for the next page; a drawn next page (`get_page.php`) holds the session for its whole draw, and the beacon waited for all of it.

## What does page_view.php do now?
- A post carrying `vp` and none of `c`, `sc`, `ad`, `xg` defines `PG_NO_SESSION` (with `$_SESSION = array()`) before `init.php`: the speed branch reads nothing of the session (rate limit by address, signature by day, `pg_request_is_automated()` by user agent). Staff never get the beacon (`pg_vitals_beacon_wanted()`).
- Measured after the fix, the same 3 s hold: speed beacon 9 ms, still counted; its answer no longer sets a session cookie for a visitor who had none.
- Pinned by `test_vitals_beacon_alone_opens_no_session` in `tests/vitals_beacon_test.php` (PR #17289).

## Which beacons still wait for the session, and why?
- The page-view payload (`p`/`s`): `init_tracking()` finds and stores `visitor_id` in the session; without it every cached page would open a new visitor row.
- The clicks beacon (`c`, with or without `vp`): its gate refuses a signed-in user (`USER_LOGGED_IN`, from the session).
- A site search click (`sc`): its once-a-visit list is in the session (`pg_site_search_seen()`). A pop-up event (`ad`): staff check and the cart's order id. A click goal (`xg`): the staff check of `pg_experiment_request_context()`.
- Their own work stays near 10 ms; a slow hit of theirs is the other request of the browser. If the next reports still show `page_view.php` slow, the next step is the request that holds the session (a slow drawn page), not the beacon.

## What was checked and is not a cost?
- The visitor lookup of `init_tracking()` uses `idx_dedup` (ip_address, stop_timestamp); `update_visitor_page_data()` reads and updates by primary key; the rollup writes are one upsert each. The old-visitor sweep deletes in id windows with a pause (`visitor_retention.php`), so it does not hold the table.
