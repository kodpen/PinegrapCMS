---
name: workspace-screen-load-cost
description: What workspace.php (the channel screen) costs on load, measured on a seeded sandbox: the menu's unread count capped at 100 per channel (WS_SIDE_UNREAD_CAP), what is left and its figures
---

## What does a load of workspace.php do?
- The page itself draws only a skeleton; the time is in `pg_page_shell()` (the main menu), `ws_screen_assets()` (`ws_screen_config()`, a 300 KB `#ws-config` of which 220 KB is 4,300 strings) and the footer. About 85 queries; the page weighs some 570 KB.
- On a sandbox with opcache: 41 ms with an empty Workspace. Without opcache (PHP's built-in server runs as CLI, `opcache.enable_cli` off) loading `includes/workspace/bootstrap.php` alone took 170 ms: measure with `php -d opcache.enable_cli=1 -S …`, or the figures are compile time.
- The first request after signing in on the sandbox can wait seconds behind the dashboard's own background requests: the built-in server answers one request at a time. Not the screen's cost.

## What was the largest cost, and what was done?
- The main menu's Workspace list is printed with every workspace screen (`ws_side_payload()` in `nav.php`, through `output_menu()`), and `ws_channels_for()` counted every unread message of every joined channel. With 400,000 messages in 40 channels and a reader far behind, that one query read 200,000 rows: 490 ms of a 540 ms page.
- Now `ws_side_payload()` calls `ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP)`: each channel's count stops at 100 (`ws_unread_capped_sql()`, one derived table with `LIMIT` per channel, 50 channels to a `UNION ALL` statement). The same page: 140 ms. PR #17295.
- Nothing shown changes: every count of the list is drawn as "99+" past 99 (`countBadge()`, the row pill, the tools cells), and a fold's sum passes 99 as soon as one channel reaches 100.
- `ws_sync`, `ws_bootstrap` and `ws_channels` are capped too since PR #21082 (`channel-open-reads.md`). Whole still: the Today screen (`home.php`), the recap mail and the API's channel list, as an API client reads the number. Cap a new caller only when it draws "99+" or no count.

## What is left, with its figure?
- The mentions count in `ws_channels_for()` (`ws_inbox`, `user_id` + `read_at = 0` + `kind = 'mention'`, grouped by channel): 66 ms with 20,000 unread mentions of one reader (an extreme seed); it reads all of the reader's inbox lines. A covering index would be a schema change: asked through the architect, never added in a step.
- `ws_notice_apply()`'s inbox reads: about 11 ms and 12 ms at 100,000 inbox lines.
- `ws_screen_config()` builds the Calendar's `scheduled` block (56 KB of JSON on an empty site) and the days off of four years from `ws_events`, read as one span in two queries (`ws_holiday_years()`, PR #17467).
- The strings (220 KB) go with every load uncompressed unless the server compresses; on IIS or mod_php the monitor's time includes writing the page to a slow client (`platform/performance-monitor-cost.md`).
- The channel screen's own data comes after the page through `api.php` (`ws_bootstrap` lean), which the performance monitor does not measure.

Related: docs/memory/workspace/workspace-menu-list.md, docs/memory/workspace/unread-counts-hunt.md, docs/memory/platform/performance-monitor-cost.md
