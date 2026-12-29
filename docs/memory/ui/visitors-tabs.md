---
name: visitors-tabs
description: The frame of the Visitors screen (plan visitors-by-record, CI2): six tabs with their own addresses, which section sits in which, how an old section address finds its tab, the period field, Overview
module: visitor_periods
---

## Which tabs are there, and which section sits in which?
- `pg_visitors_tabs()` (`includes/fn/visitor_periods.php`) is the only list: Overview, Visitors (traffic, sources, places), Content (content), Search (google, pages, site_search, ai), Conversions (conversions, cart_recovery), Experience (clicks, speed). Its address is `visitors.php?tab=<name>`.

Related: docs/memory/ui/visitors-screen.md, docs/memory/plans/visitors-by-record-screens.md
