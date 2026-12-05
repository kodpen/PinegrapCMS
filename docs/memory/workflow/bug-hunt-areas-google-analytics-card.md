---
name: bug-hunt-areas-google-analytics-card
description: The bug hunt in the Google Analytics card (2026-12-05): the GA4 report, its schedule, what is kept and shown, errors and a revoked connection
module: google_analytics
---

## Which area was it?
- `includes/fn/google_analytics.php`, `google_analytics_job.php`, the dashboard's card (`includes/dashboard/widgets/widget_32.php`) and the new dashboard's card (`includes/dashboard/v2/cards/ga.php`), read against `api/google-analytics-card.md`.
