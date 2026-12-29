---
name: visitors-screen
description: The Visitors screen (visitors.php): the period and its query string, the section loader and contract, the shell helpers, its CSS/JS bundles, the Visitors menu and panel search
module: visitor_periods
---

## What is the screen?
- `visitors.php`: `validate_visitors_access()`, the tab and the period from `$_GET`, the head (title, Saved reports), the strip with the six tabs and the period field, then the open tab's sections alone (`pg_visitors_render_sections($names, …)`). Tabs, period field and Overview: [[visitors-tabs]]. What a section may read and edit: `ui/visitors-section-rules.md`.
- Its stylesheet `assets/css/pg_visitors.src.css` (`pg_css_bundles()`, linked through `pg_visitors_style_url()` in the head) and script `assets/js/pg_visitors.src.js` (`pg_js_bundles()`); Chart.js is loaded only when a section printed a `data-pg-chart` canvas.

## How is the period read?
- `pg_visitor_period($request, $now)` (`includes/fn/visitor_periods.php`, pure): `p` in today, yesterday, 7d, 30d, 90d, month, last_month, custom (`from`, `to` Y-m-d; reversed dates swapped, a future day becomes today, one end a one-day range); anything else is 7d. `compare` is on unless `'0'`.
- Answers `from`/`to`, `from_ts`/`to_ts` (to excluded; today ends now), `days`, `grain` (hour 1 day, day ≤31, week ≤120, month), `previous_*`: the same days just before; this month against the same days of last month (cut to its end); last month against the month before.
- Ending today, the earlier period is cut at the same wall-clock time of its last day (widget 5's rule), DST-safe.
- `pg_visitor_period_bucket()` / `_buckets()`: chart buckets, weeks start on Monday. `pg_visitor_period_query($period, $change)`: the query string a link keeps (`p`, the range for custom, `compare=0`).
- The period field offers today, 7d, 30d, 90d and custom; an address with another key still opens and is named in the field.
- The calendar fields post the site's date order; `visitors.php` turns them into Y-m-d with `prepare_form_data_for_input()` before the pure function.

## How does a section land?
- `pg_visitors_sections()` (same module): name => heading, in screen order: alerts, traffic, conversions, cart_recovery, sources, content, site_search, google, pages, speed, clicks, ai, places; its tab is in `pg_visitors_tabs()`.
- The file `includes/visitors/<name>.php` (gate `PG_VISITORS_SCREEN`) defines `pg_visitors_section_<name>($period, $user)` returning HTML or `''`. The loader includes it when `pg_visitors_section_exists()`; the screen is not edited.
- Over a long period of a large site some come after the page: [[visitors-late-sections]].
- Draw with `includes/visitors/shell.php`: `pg_visitors_section()` (anchor `pg_visitors_anchor()`), `pg_visitors_block()`, `pg_visitors_tile()`, `pg_visitors_change()` (none or 0 before: a dash read out as "No earlier figure", never 0 %), `pg_visitors_change_cell()`, `pg_visitors_bars()`, `pg_visitors_table()` (text escaped, `array('html'=>…)` raw, `limit`, `hide_first`), `pg_visitors_empty()`, `pg_visitors_chart()` (canvas `aria-hidden`, JSON beside it, the figures in a hidden box). The look: `visitors-screen-look.md`.
- Each section edits only its labelled block in `pg_visitors.src.css`.

## What do the menu and search show?
- Menu item 6 opens `visitors.php`: Overview, then the other tabs of `pg_visitors_open_tabs()` (`.pg-menu-anchor`, the open one marked); the old screens of Site Search, Page Speed and AI Visibility answer a 301 to their section; then Saved reports, Create a visitor report, the order and shipping block, Search Console settings, external analytics. `visitors.php` is in the active-menu switch.
- Panel search: "Visitors" → `visitors.php`. Help: `get_help_url.php` `visitors` → `visitors#overview`.

## What pins it?
- `tests/visitor_periods_test.php` (presets, month lengths, same-hour cut, DST, custom, bad input, Monday weeks, query) and `tests/visitors_shell_test.php` (change, escaping, chart data, section list); the tabs: `tests/visitors_tabs_test.php`.
