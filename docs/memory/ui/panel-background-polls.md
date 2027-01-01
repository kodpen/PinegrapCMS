---
name: panel-background-polls
description: Every panel page's background polls (bell count, heartbeat, sitemap check): session lock released, timers paused in a hidden tab, the lazy My Account link, the idle settings bar
---

## Which background calls does every panel page make?
- `check_unread_notifications` on load and every 20 s (it also answers a Workspace call's rings, and looks every 5 s while a call is live: `workspace/calls-ring-card.md`; every 10 s in the one tab in front whose Assistant column watches the screen: `workspace/assistant-screen-mcp.md`), `user_online_check` (heartbeat) on load and every 50 s, `sitemap_check` once on load; all through `api.php` (`backend.src.js`).

## Why do their handlers call `session_write_close()`?
- PHP's file session runs one request of a session at a time. These handlers only read `$_SESSION`, but held the lock to the end, so a screen opened just after load, or from another panel tab, waited 90-150 ms behind a poll (#6078, PR #6124).
- `pg_panel_check_unread_notifications()` closes right after `validate_user()`, `pg_panel_user_online_check()` and `pg_panel_sitemap_check()` right after `validate_token()`. Anything written to `$_SESSION` after the close is silently lost: a handler that starts writing the session must move or drop its close.
- `pg_panel_get_widget_data()` did the same before.

## Why do the timers stop in a hidden tab?
- `pg_poll_while_visible(poll, ms)` in `backend.src.js` runs the interval only while `document.hidden` is false; on return to sight it polls once at once and restarts. The caller still makes the load call itself. A background tab used to send ~4 requests a minute for nothing (#6087, PR #6124).

- While its answer is out it asks nothing more (`pg_one_at_a_time()`; ask returns its promise, one older than two minutes counts as lost, one older than a round is asked again when the tab comes back). Before, a server whose workers were all busy for 45 s got three to seven questions from each open tab, and the browser's six connections were gone for what the person pressed (#24263). A new timer goes through one of the two functions.

## Why does the My Account row link to `my_account_link.php`?
- `get_page_type_url('my account')` falls back to `pg_sw_page_type_widget_url()`, which scans every designed page's tree (~19 ms, 1.6 MB on 286 pages) and was run on every panel request just to draw the row (#6084, PR #6124).
- The row now links to `my_account_link.php`, which checks the session, looks the page up and redirects with `go()`; without an account page it goes to the built-in account screen through `pg_my_account_url()` (`core/my-account-back-link.md`). The lookup rules (design order, reachable folder, #4451) are unchanged.

## Why is the settings modal's loading bar paused?
- The closed `#pg_settings_modal` stays `display: flex` (Bootstrap 6 `.dialog`), so `.pg-sm-progress::after`'s infinite `pg-sm-slide` ran on every panel page. It is `paused` by default and `running` only under `.pg-sm.is-busy` (#6063, PR #6124).
