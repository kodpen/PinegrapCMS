---
name: data-site-overview
description: Start file of Data on a site page: a table's Site access, the Data widget, data_rows.php, pg_data.js, Data with the Workspace off; decisions, rules, files, what was left out
module: data_site, data_view, data_tables, widgets_data_view
---

## What is it?
- A Data table (`workflow-tables-overview.md`) opened to the site by whoever manages it: View, Add, Update, Delete, each for Nobody, Named people, Every signed-in member or Everyone (View and Add only), and the columns the site reads and writes.
- The Data system widget shows it on a page as a chart or a table; a page a developer writes reads and writes rows through `data_rows.php` with `pg_data.js`.
- Data works with the Workspace off: its screen, menu row "Data tables", API routes.
- Built in 2026.11.0 by #15862 to #16003 (each PR in its topic file); bug hunts to #16057.

## Which decisions bind it?
- Owner (2026-12-17): a system widget shows a table; a site page writes under four permissions; a table is closed until opened; no rule is loosened for one use (`workflow/decisions-made-product-246.md`).
- Owner (2026-12-17): five columns and `ws_wtable_site_people`, no other schema (`workflow/decisions-made-schema-75.md`).
- Owner (2026-12-17): Data leaves the Workspace as flows did, `ws_` names kept (`workflow/decisions-made-workspace-76.md`).
- Architect (2026-12-17): a row belongs to the person who added it, wherever (`data-site-access.md`).
- Architect (2026-12-17): an add sent again is the same add (`data-site-add-key.md`).

## Which rules does every change keep?
- A site visitor reads or writes only through `pg_data_site_may()` and the columns the rules open; a closed column's name and cells never leave the server. Only plain column kinds open.
- What one tool or game wishes is met inside these rules or not at all.
- The token proves where a request came from, never that a value is true: values are checked on the server.
- Rows keep their store (`cells`, 5,000 a table): no MySQL JSON function, no new index, nothing renamed. A site write uses the team's own checks, never a copy, never a member's team rights.
- A site write starts no flow, webhook or notification unless the rules say so; they start off.

## Which file holds what?
- Store, levels, rules, row scope: `data-site-access.md`; the Share window's "Site access" tab: `data-site-access-tab.md`; API and MCP: `data-site-access-api.md`, `data-tables-api.md`.
- `data_view.php`: `data-view.md`; the Data widget: `designer/data-view-widget.md`, `designer/data-view-widget-panel.md`.
- `data_rows.php`: `data-site-rows.md`, `data-site-writes.md`, `data-site-add-key.md`, `waf/data-rows-endpoint.md`; `pg_data.js`: `data-site-script.md`.
- Workspace off: `data-tables-gate.md`, `data-tables-screen.md`, `ui/main-menu-data-row.md`, `automation-flows-bell.md`.
- Bug hunts: `data-site-writes-hunt.md`, `data-site-script-hunt.md`.

## What was left out?
- No ready-made form or widget with which a visitor adds, changes or removes a row: the endpoint and `pg_data.js` are for a page a developer writes. The Data widget only shows.
- Rows a member added in the panel count toward their site limits and own rows.
- The rules' `captcha` and `events` work on the server, but neither the tab nor the API sets them: both stay off (the captcha: issue #16078).
- A short code, counter or card formats, a page per record, joins, a JSON column; the widget inside a blog post's text.
- The chart uses the light palette, a white card on a dark page. The panel offers only tables the person manages (issue #16077).
- Workspace off: a table share rings the bell but wakes no device until #16071 lands (issue #16047).

## What did no real device try?
- Screens ran on a sandbox in a desktop browser. Limits by address (its address is not counted), a captcha on an add and a lost answer's resend on a phone: unit tests only.

## How is a part added?
- In `includes/fn/data_site.php` behind `pg_data_site_may()` and the open columns, tested in `tests/data_rows*_test.php`; a rule key in `pg_data_site_rules_read()` and `pg_data_site_rules_check()` together.
