---
name: bug-hunt-areas-google-analytics-card
description: The bug hunt in the Google Analytics card (2026-12-05, #13785): a failed reading now shown beside the kept figures, source shares of every session, a reading kept off a property chosen meanwhile
module: google_analytics
---

## Which area was it?
- `includes/fn/google_analytics.php`, `google_analytics_job.php`, the dashboard's widget 32 (`includes/dashboard/widgets/widget_32.php`) and the new dashboard's card (`includes/dashboard/v2/cards/ga.php`, drawn by `assets/js/pg_dash_cards_visitors.js`), read against `api/google-analytics-card.md`.

## What was fixed?
- A failed reading (a revoked or disconnected Google account, a refused property) keeps the last report, and both cards drew it with no word of the failure: figures weeks old looked current. Now `pg_ga_failure_text()` is drawn above widget 32's figures and under the new card's dates (`.pg-dash-ga-failed`), as the empty card already did.
- The new card's "Traffic sources" bar took its shares of the five kept sources only, so Google showed 60% when it brought 15% of the sessions. `pg_dashboard_v2_source_shares()` takes the period's sessions and folds the unlisted ones into "Other".
- A reading started for property A that finished after A was changed to B (or let go) saved A's report and error under B. `pg_ga_refresh()` saves through `pg_ga_state_merge()`, which drops the result when the chosen property is no longer the one read.
- Widget 32's columns had no `min-width:0`, so a long page path pushed the lists past the card's edge and hid the views and sessions.

## What was read and found clean?
- The periods (noon-based, daylight saving safe), the four request bodies, parsing by range name or `date_range_N`, rounding, an empty property, the cache window and a clock set back, the property id filter, the state parse, escaping of page paths and Google's words, the card gates (role < 3 or `manage_visitors`, a property chosen) and the job's web gate.

## What is left?
- The period is counted in the site's time zone, not the GA4 property's; a property in another zone gets days shifted by its offset. Not changed: it needs the property's zone read from the Admin API.
