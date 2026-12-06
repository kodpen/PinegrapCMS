---
name: bug-hunt-areas-visitor-insights
description: Bug hunt of the Visitors Speed and AI Visibility sections' markup (visitor_insights.php) on 2026-12-06: three faults fixed, what read clean, what was left
module: visitor_insights
---

## Which area and files?
- `includes/fn/visitor_insights.php`: the period of the old links, how a page speed figure is written and rated, the Speed and AI Visibility sections' markup and escaping (`ui/visitors-speed-section.md`, `ui/visitors-ai-section.md`). Hunted in PR `[iş] Bug hunt: visitor speed and AI visibility`.
- Earlier hunts of the figures behind it: `bug-hunt-areas-page-vitals.md`, `bug-hunt-areas-ai-visibility-crawlers.md`.

## What was fixed?
- A figure rounded onto a threshold read as the limit in the other rating's colour: LCP 2549 ms showed "2.5 s" in needs-work yellow, CLS 0.104 "0.10". `pg_vitals_display()` adds a place until the text keeps the rating (the dashboard perf tile uses it too).
- A share short of all rounded to "100% good" (1 poor of 300 views), one above none to "0%". `pg_visitor_insight_percent()` stops at 99 and 1.
- In Monitor mode a bot whose switch is off was marked "Blocked by the firewall" in red beside the fetches it made: Monitor mode serves and counts it (`visitors/ai-fetch-counter.md`). It now reads "Would be blocked (Monitor mode)".
- Tests: `tests/visitor_insights_test.php`.

## What read clean?
- Escaping: tiles, block and table headings, plain table cells, bot and assistant names, page links (`target=_blank rel=noopener`), the chart's JSON (`JSON_HEX_*`) and hidden table; amounts through `prepare_amount()` (minor units / 100).
- `pg_visitor_insight_window()` across clock changes, `pg_visitor_insight_overview_query()`, the day loop of "Fetches by day" from noon, the firewall-off note, the speed tiles and slowest pages, the trend's two-day minimum, `pg_visitor_ai_page_rows()`.

## What was left?
- "Fetches by day" and the speed trend chart one point a day whatever the period: a long custom range draws hundreds of points, and "Today" one point for the AI chart. The memory names them by day, so it was not changed.
- The trend's LCP is rounded to 0.01 s and the chart's hidden table writes one place, so 2.549 s can read "2.6 s" there; the hidden table is `includes/visitors/shell.php`, outside the area.
- A bot name a later catalogue dropped is listed as an agent with its switch off (`pg_ai_fetch_bot_totals()`, `ai_visibility.php`), so it reads blocked or would-be-blocked; outside the area.
