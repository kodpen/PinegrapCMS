---
name: bug-hunt-areas-ai-visibility-crawlers
description: Bug hunt of AI visibility and AI crawlers (2026-12-05): AI fetch figures, unfetched pages, the AI section of robots.txt, llms.txt; what was fixed and what read clean
---

## Which area and files?
- `includes/fn/ai_visibility.php`, `includes/fn/ai_crawlers.php` and their screens: the AI Visibility section of Visitors (`pg_visitor_ai_section()`), `GET /reports/ai-visibility`, the counter in `waf.php` (`waf_ai_fetch_*`), `get_robots.txt.php`, `get_llms.txt.php` and the AI Crawlers card of Site Settings › SEO.
- Hunted in PR #13760 `[iş] Bug hunt: AI visibility and AI crawlers`.

## What was fixed?
- The firewall writes the AI fetch counter and is off on a new site (`waf_enabled` default 0): the section showed zeros with each bot marked Allowed or Blocked by the firewall. It now says "Firewall off" and that nothing is counted (`ui/visitors-ai-section.md`).
- A page the bot was refused (archived 410, behind a login, a redirect) was filed as a page read: `get_page.php` names it before its folder checks. The answer's status now decides (`visitors/ai-fetch-counter.md`).
- With several pages marked home, a fetched root could leave the kept home among "Sitemap pages no AI fetched" (`visitors/ai-visibility-figures.md`).

## What read clean?
- robots.txt: the AI groups at the top, crawlers the operator names left to its text, Content-Signal merged into the operator's catch-all or our own group, `search=no` for a closed catch-all, the byte-identical file with the section off.
- llms.txt: routing and the 404 when off, line cleaning and truncation, bracket and backslash escaping in titles, page filter as the sitemap's, home first then views.
- The counter's verdicts, cancel on `waf_deny()`, the page cache's page id, the bucket key; the 400-day sweep; referrals from raw rows and the daily summary with its boundary; the top-pages cut and deleted-page labels; the API window and limit.

## What was left?
- The "Fetches by day" chart adds unverified claims under the label "AI fetches", while the tile of that name leaves them out; the memory names the chart "every bot together", so it was not changed.
- llms.txt takes the first of several home pages for the title and description, the sitemap the newest; the root serves any of them, so neither is wrong.
