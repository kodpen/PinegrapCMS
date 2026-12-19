---
name: visitor-texts-hunt
description: Hunt of the referring address and user agent list (visitor_texts): writer, readers, prune, Database Engine count; what was fixed, what read clean, what was left
module: visitor_texts
---

## What was read?
- `includes/fn/visitor_texts.php` whole, and the calls into it: `init_tracking()` in `includes/fn/seo.php`, the summary dimensions, the summarize-day query and the prune call in `includes/fn/visitor_retention.php`, the Database Engine card in `database_engine.php`.
- The readers that take its SQL: `view_visitor_report.php` (grouping, filter, detail list, CSV), `includes/fn/visitor_report.php`, `includes/fn/visitor_figures.php` (`pg_visitor_breakdown()`, GET /reports/visitors?by=device), `view_visitor.php`.

Related: docs/memory/visitors/visitor-texts-list.md
