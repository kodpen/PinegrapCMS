---
name: workspace-ai-read-report
description: Pinegrap AI's read_report (agent-reach AR2): the reports and routes it reads, periods, the asker as the caller, a closed channel, figures only, the cash flow apart
---

## Which reports does read_report read? (PR #14811)
- `ws_report_ai_catalogue()`: sales, products_sold (its own reader, `orders:read`), visitors, traffic, search, top_content, page_clicks, page (`/reports/pages` with the required `page_id`, `assistant-screen-block.md`; a Studio request is offered it alone), lead_sources, cart_recovery, customer_value, delivery, vitals (`/reports/*`), seo_issues (`seo.issues`), not_found (`seo.not_found`), aging, vat, profit (`erp.reports.*`, `erp:read`), cash_flow (`erp.reports.cashflow`, `erp_cash:read`).
- erp_dashboard (`erp.dashboard`) and cash_forecast (`erp.reports.cash_forecast`, `erp_cash:read`, 90 days; PP3c #17339). ERP ones only while the ERP runs.
- period: last_7_days, last_30_days (default), this_month, last_month, this_year, last_year or YYYY-MM, never past today (`ws_report_ai_period()`); the two years are fiscal years in profit, cash_flow and aging (`erp-fiscal-year-periods.md`); `ws_report_ai_query()` turns it into the route's query (sales by month and delivery by year over 62 days).
- customer_value and seo_issues have no period; seo_issues reads 20 findings, as the route's 50 pass the tool answer's 12,000 characters (PR #14830).
- The answer's period names what the route read (`ws_report_ai_period_read()`): delivery's month or twelve months, not_found from the first day up to now, aging open on the last day.
- by: sales' group (`group_by` of the route, 12 groups; by day or month without it), visitors' split (channel by default), lead_sources' split, aging's direction. order: what a list is ranked by, and how a cut list is told: `assistant-report-order-and-cut.md`.

## How is the person who asked the caller?
- `api_load_owner()` of the asker; the key's scopes narrowed with `api_effective_scopes()` (`api_owner_scopes()`: the panel rights the report's screen opens to). Lacking the scope answers "The person who asked may not open the … report in the panel" and the model is told not to guess.
- The route's own handler runs in this request as a `POST /batch` entry does (`ws_report_ai_route_run()`): validated by `api_validate_input()`, answer caught by `api_send_capture()`, request state and `api_current_scopes()` put back. The API's files are loaded with `PG_API_ENTRY` defined (`ws_report_ai_api_load()`). `api_current_app()` is never set: it cannot be unset and would make the rest of the request an API call (direct messages, a task's application).
- A handler that reads its owner from the application is run through its `_for` row function with the asker (`ws_report_ai_route_for()`): top_content, page, erp_dashboard, cash_forecast.
- cash_flow alone runs the functions its handler runs (`ws_report_ai_cash_flow()`): the handler reads the cash right from `api_current_app()`; here `erp_api_owner_from()` of the asker.
- A request asked where whoever answers may not be asked (`ws_ai_loop_channel_allowed()`) reads no report (`ws_report_ai_channel_passes()`); a note's request has no channel.

## What does read_report leave out?
- Figures only (`ws_report_ai_figures()`): customer_value's top customers, aging's and profit's accounts, aging's `openings_by_account`, the dashboard's `top_overdue` accounts, the cash forecast's items, each not-found row's referrer, a list's cursor. Money is text with its currency (`assistant-money-told.md`). SEO findings' pages and products become known records (`ws_ai_seen_add()`), so a change may be proposed; so do the not-found addresses, as `redirect:<id>`.
- `search` finds an address of not_found: `assistant-old-address-redirect.md`.

## Tests?
- `tests/workspace_ai_report_tools_test.php`; `tests/workspace_channel_tool_list_test.php` (no channel-tool entry names read_report).

Related: assistant-report-order-and-cut.md, workspace-ai-reading-tools.md, api/api-visitor-reports.md, api/api-seo-not-found.md
